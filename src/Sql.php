<?php

declare(strict_types=1);

namespace Dumps;

/**
 * SQL query capture + N+1 detection. Framework-agnostic on purpose: the Laravel
 * provider just funnels `DB::listen` events into {@see Sql::record()}, so the
 * logic here is unit-testable without booting a framework.
 *
 * When watching, each query is streamed as a `type:query` payload; at request
 * end {@see Sql::finalize()} flags any normalized query that ran repeatedly as
 * a `type:n1` warning (a likely N+1).
 */
final class Sql
{
    private static bool $watching = false;

    private static bool $shutdownRegistered = false;

    /** normalized SQL => count (this request). */
    private static array $counts = [];

    /** normalized SQL => a representative sample for the warning. */
    private static array $samples = [];

    /** Start watching queries for the rest of this request. */
    public static function watch(): void
    {
        self::$watching = true;
        if (! self::$shutdownRegistered) {
            self::$shutdownRegistered = true;
            register_shutdown_function([self::class, 'finalize']);
        }
    }

    public static function watching(): bool
    {
        return self::$watching || getenv('DUMPS_SQL') === '1';
    }

    /**
     * Record + stream one executed query.
     *
     * @param  array<int|string, mixed>  $bindings
     * @param  float  $timeMs  execution time in milliseconds
     */
    public static function record(string $sql, array $bindings, float $timeMs, string $connection): void
    {
        if (! Dumps::enabled() || ! self::watching()) {
            return;
        }

        $normalized = self::normalize($sql);
        self::$counts[$normalized] = (self::$counts[$normalized] ?? 0) + 1;
        self::$samples[$normalized] = ['sql' => $sql, 'connection' => $connection];

        $slowMs = (float) (getenv('DUMPS_SLOW_MS') ?: 100);
        [$file, $line] = self::caller();

        Dumps::transmit([
            'type' => 'query',
            'site' => self::site(),
            'context' => PHP_SAPI === 'cli' ? 'cli' : 'web',
            'sql' => $sql,
            'raw_sql' => self::interpolate($sql, $bindings),
            'bindings' => array_map([self::class, 'displayBinding'], array_values($bindings)),
            'time_ms' => round($timeMs, 2),
            'connection' => $connection,
            'slow' => $timeMs > $slowMs,
            'file' => $file,
            'line' => $line,
        ]);
    }

    /** Emit N+1 warnings for repeated queries; called on shutdown. */
    public static function finalize(): void
    {
        if (! Dumps::enabled()) {
            self::reset();

            return;
        }
        $threshold = max(2, (int) (getenv('DUMPS_N1_THRESHOLD') ?: 2));
        foreach (self::$counts as $normalized => $count) {
            if ($count >= $threshold) {
                Dumps::transmit([
                    'type' => 'n1',
                    'site' => self::site(),
                    'context' => PHP_SAPI === 'cli' ? 'cli' : 'web',
                    'sql' => self::$samples[$normalized]['sql'] ?? $normalized,
                    'connection' => self::$samples[$normalized]['connection'] ?? '',
                    'count' => $count,
                ], blocking: true);
            }
        }
        self::reset();
    }

    private static function reset(): void
    {
        self::$counts = [];
        self::$samples = [];
    }

    /** Inline bindings into the SQL for a copy-pasteable statement. */
    private static function interpolate(string $sql, array $bindings): string
    {
        foreach ($bindings as $binding) {
            $value = match (true) {
                is_null($binding) => 'null',
                is_bool($binding) => $binding ? '1' : '0',
                is_int($binding), is_float($binding) => (string) $binding,
                default => "'".str_replace("'", "''", (string) self::displayBinding($binding))."'",
            };
            $pos = strpos($sql, '?');
            if ($pos === false) {
                break;
            }
            $sql = substr_replace($sql, $value, $pos, 1);
        }

        return $sql;
    }

    /** Collapse a query to a template so N+1 repeats group together. */
    private static function normalize(string $sql): string
    {
        $sql = strtolower(trim($sql));
        $sql = preg_replace('/\s+/', ' ', $sql) ?? $sql;
        // Inlined literals -> ? so value-different repeats still group.
        $sql = preg_replace("/'[^']*'/", '?', $sql) ?? $sql;
        $sql = preg_replace('/\b\d+\b/', '?', $sql) ?? $sql;

        return $sql;
    }

    private static function displayBinding(mixed $binding): mixed
    {
        if (is_scalar($binding) || is_null($binding)) {
            return $binding;
        }
        if (is_object($binding)) {
            if ($binding instanceof \DateTimeInterface) {
                return $binding->format('Y-m-d H:i:s');
            }
            if (method_exists($binding, '__toString')) {
                return (string) $binding;
            }
        }

        return json_encode($binding) ?: 'binding';
    }

    /** First app-code frame (skips vendor + this package). */
    private static function caller(): array
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $file = $frame['file'] ?? '';
            if ($file === '' || str_contains($file, '/vendor/') || str_contains($file, '/dumps/src/')) {
                continue;
            }

            return [$file, $frame['line'] ?? 0];
        }

        return ['', 0];
    }

    private static function site(): string
    {
        $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? null;
        if (is_string($host) && $host !== '') {
            return strtok($host, ':');
        }

        return PHP_SAPI === 'cli' ? 'cli' : 'unknown';
    }
}
