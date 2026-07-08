<?php

declare(strict_types=1);

namespace Dumps;

/**
 * Automatic captures for logs, mail, jobs, and outgoing HTTP-client calls.
 *
 * Framework-agnostic on purpose (each method takes already-extracted plain
 * values) so it's unit-testable without Laravel; the service provider does the
 * framework-specific event extraction and calls these.
 */
final class Capture
{
    /** A `Log::info()/error()/…` write. */
    public static function log(string $level, string $message, array $context = []): void
    {
        if (! Dumps::enabled()) {
            return;
        }
        [$file, $line] = self::caller();
        Dumps::transmit([
            'type' => 'log',
            'site' => Dumps::site(),
            'context' => Dumps::sapi(),
            'level' => strtolower($level),
            'message' => self::truncate($message, 20000),
            'data' => $context === [] ? null : Cloner::clone($context),
            'file' => $file,
            'line' => $line,
        ]);
    }

    /** A sent email. */
    public static function mail(
        string $subject,
        array $from,
        array $to,
        array $cc = [],
        array $bcc = [],
        ?string $html = null,
        ?string $text = null,
    ): void {
        if (! Dumps::enabled()) {
            return;
        }
        Dumps::transmit([
            'type' => 'mail',
            'site' => Dumps::site(),
            'context' => Dumps::sapi(),
            'subject' => $subject,
            'from' => array_values($from),
            'to' => array_values($to),
            'cc' => array_values($cc),
            'bcc' => array_values($bcc),
            'html' => $html !== null ? self::truncate($html, 300000) : null,
            'text' => $text !== null ? self::truncate($text, 100000) : null,
        ]);
    }

    /** A queued/processed/failed job. */
    public static function job(string $name, ?string $connection, ?string $queue, string $status): void
    {
        if (! Dumps::enabled()) {
            return;
        }
        Dumps::transmit([
            'type' => 'job',
            'site' => Dumps::site(),
            'context' => Dumps::sapi(),
            'name' => $name,
            'connection' => $connection,
            'queue' => $queue,
            'status' => $status,
        ]);
    }

    /** An outgoing HTTP-client request/response. */
    public static function http(string $method, string $url, ?int $status, ?float $ms = null): void
    {
        if (! Dumps::enabled()) {
            return;
        }
        Dumps::transmit([
            'type' => 'http',
            'site' => Dumps::site(),
            'context' => Dumps::sapi(),
            'method' => strtoupper($method),
            'url' => $url,
            'status' => $status,
            'time_ms' => $ms !== null ? round($ms, 2) : null,
        ]);
    }

    /** A dispatched application event. */
    public static function event(string $name, mixed $payload = null): void
    {
        if (! Dumps::enabled()) {
            return;
        }
        Dumps::transmit([
            'type' => 'event',
            'site' => Dumps::site(),
            'context' => Dumps::sapi(),
            'name' => $name,
            'data' => $payload === null ? null : Cloner::clone($payload),
        ]);
    }

    /** A gate/policy authorization check. */
    public static function gate(string $ability, bool $allowed, ?string $user = null, array $arguments = []): void
    {
        if (! Dumps::enabled()) {
            return;
        }
        Dumps::transmit([
            'type' => 'gate',
            'site' => Dumps::site(),
            'context' => Dumps::sapi(),
            'ability' => $ability,
            'result' => $allowed ? 'allowed' : 'denied',
            'user' => $user,
            'arguments' => $arguments === [] ? null : Cloner::clone($arguments),
        ]);
    }

    /** A Livewire component's state (on render/update). */
    public static function livewire(string $component, array $properties): void
    {
        if (! Dumps::enabled()) {
            return;
        }
        Dumps::transmit([
            'type' => 'livewire',
            'site' => Dumps::site(),
            'context' => Dumps::sapi(),
            'component' => $component,
            'data' => Cloner::clone($properties),
        ]);
    }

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

    private static function truncate(string $s, int $max): string
    {
        return strlen($s) > $max ? substr($s, 0, $max)."\n…(truncated)" : $s;
    }
}
