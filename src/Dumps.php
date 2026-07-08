<?php

declare(strict_types=1);

namespace Dumps;

/**
 * Core entry point: config resolution, caller location, and the (dependency-
 * free) HTTP transport to the dpld dumps receiver.
 *
 * Config comes from environment variables the dpld daemon injects into every
 * php-fpm pool it serves:
 *   DUMPS_ENABLED=1  DUMPS_HOST=127.0.0.1  DUMPS_PORT=9912
 * so `dumps()` needs no config file and is a no-op anywhere those aren't set.
 */
final class Dumps
{
    /** Dumping is on only when the daemon has enabled it for this site. */
    public static function enabled(): bool
    {
        return self::env('DUMPS_ENABLED') === '1';
    }

    public static function make(array $values, string $file, int $line): Dump
    {
        return new Dump($values, $file, $line);
    }

    /** Originating site (host) so the app can group by app. */
    public static function site(): string
    {
        $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? null;
        if (is_string($host) && $host !== '') {
            return strtok($host, ':');
        }

        return PHP_SAPI === 'cli' ? 'cli' : 'unknown';
    }

    /** Coarse runtime context. */
    public static function sapi(): string
    {
        return PHP_SAPI === 'cli' ? 'cli' : 'web';
    }

    /** File + line of the user code that called dumps()/dumpsd(). */
    public static function caller(): array
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
        // Frame 1 is the dumps()/dumpsd() helper; its caller location lives on
        // that same frame's file/line.
        $frame = $trace[1] ?? $trace[0] ?? [];

        return [$frame['file'] ?? 'unknown', $frame['line'] ?? 0];
    }

    /**
     * POST a payload to the receiver. Fire-and-forget by default (tiny timeout,
     * errors swallowed) so it never slows a request; `blocking` waits for the
     * ack (used by dump-and-die so the dump isn't lost before exit()).
     */
    public static function transmit(array $payload, bool $blocking = false): void
    {
        if (! self::enabled()) {
            return;
        }
        $host = self::env('DUMPS_HOST') ?: '127.0.0.1';
        $port = self::env('DUMPS_PORT') ?: '9912';
        $json = json_encode(
            $payload,
            JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES
        );
        if ($json === false) {
            return;
        }

        $timeout = $blocking ? 1.0 : 0.15;
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nConnection: close\r\n",
                'content' => $json,
                'timeout' => $timeout,
                'ignore_errors' => true,
            ],
        ]);
        // Suppress every warning (connection refused when the app is closed,
        // timeouts, etc.) — dumping must never affect the running app.
        @file_get_contents("http://{$host}:{$port}/", false, $context);
    }

    /**
     * Block until the app resumes a paused dump. Long-polls the daemon, which
     * holds the request open until Continue/Stop is clicked (or its own
     * timeout). Fails open ("continue") so a closed app never hangs the site.
     */
    public static function awaitResume(string $token): string
    {
        if (! self::enabled()) {
            return 'continue';
        }
        $host = self::env('DUMPS_HOST') ?: '127.0.0.1';
        $port = self::env('DUMPS_PORT') ?: '9912';
        $context = stream_context_create([
            'http' => ['method' => 'GET', 'timeout' => 600, 'ignore_errors' => true],
        ]);
        $body = @file_get_contents("http://{$host}:{$port}/dumps/pause/{$token}", false, $context);

        return trim((string) $body) === 'stop' ? 'stop' : 'continue';
    }

    private static function env(string $key): ?string
    {
        $v = getenv($key);
        if ($v !== false && $v !== '') {
            return $v;
        }
        return $_SERVER[$key] ?? $_ENV[$key] ?? null;
    }
}
