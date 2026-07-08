<?php

declare(strict_types=1);

use Dumps\Dumps;
use Dumps\NullDump;

if (! function_exists('dumps')) {
    /**
     * Dump one or more values to the Dply Local app. Returns a fluent handle:
     *   dumps($user)->label('checkout')->color('red')->screen('api');
     *
     * A no-op (returns a null object) unless DUMPS_ENABLED is set — which the
     * dpld daemon injects into locally-served .test sites, so this is safe to
     * leave in production code.
     */
    function dumps(mixed ...$args): object
    {
        if (! Dumps::enabled()) {
            return new NullDump();
        }
        [$file, $line] = Dumps::caller();

        return Dumps::make($args, $file, $line);
    }
}

if (! function_exists('dumpsd')) {
    /**
     * Dump and die — sends the values (blocking until delivered) then exits.
     * When dumps are disabled it is a complete no-op (never kills production).
     */
    function dumpsd(mixed ...$args): void
    {
        if (! Dumps::enabled()) {
            return;
        }
        [$file, $line] = Dumps::caller();
        Dumps::make($args, $file, $line)->die();
    }
}

if (! function_exists('dumpsql')) {
    /**
     * Start capturing SQL queries (and N+1 detection) for the rest of this
     * request. Each query streams to the app as it runs; repeated queries are
     * flagged as a likely N+1 at request end. A no-op when dumps are disabled.
     * (Set DUMPS_SQL=1 to watch every request without calling this.)
     */
    function dumpsql(): void
    {
        if (! \Dumps\Dumps::enabled()) {
            return;
        }
        \Dumps\Sql::watch();
    }
}

if (! function_exists('dumps_time')) {
    /**
     * Stopwatch: first call with a label starts the timer; the next call with
     * the same label reports the elapsed time to the app.
     */
    function dumps_time(string $label = 'default'): void
    {
        \Dumps\Time::mark($label);
    }
}

if (! function_exists('dumps_pause')) {
    /**
     * Dump and pause: send the value(s) and block the request until you click
     * Continue in the app (Stop terminates the request). No-op when disabled.
     */
    function dumps_pause(mixed ...$args): void
    {
        if (! \Dumps\Dumps::enabled()) {
            return;
        }
        [$file, $line] = \Dumps\Dumps::caller();
        \Dumps\Dumps::make($args, $file, $line)->pause();
    }
}

if (! function_exists('ds')) {
    /** LaraDumps-compatible alias for dumps(). */
    function ds(mixed ...$args): object
    {
        return dumps(...$args);
    }
}

if (! function_exists('dsd')) {
    /** LaraDumps-compatible alias for dumpsd(). */
    function dsd(mixed ...$args): void
    {
        dumpsd(...$args);
    }
}
