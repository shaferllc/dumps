<?php

declare(strict_types=1);

namespace Dumps;

/**
 * Simple stopwatch. `dumps_time('label')` the first time starts a timer; the
 * next call with the same label reports the elapsed milliseconds as a
 * `type:time` payload.
 */
final class Time
{
    /** label => start time (seconds, high-res). */
    private static array $timers = [];

    public static function mark(string $label): void
    {
        if (! Dumps::enabled()) {
            return;
        }
        if (! isset(self::$timers[$label])) {
            self::$timers[$label] = microtime(true);

            return;
        }
        $elapsedMs = (microtime(true) - self::$timers[$label]) * 1000;
        unset(self::$timers[$label]);

        Dumps::transmit([
            'type' => 'time',
            'site' => Dumps::site(),
            'context' => Dumps::sapi(),
            'label' => $label,
            'time_ms' => round($elapsedMs, 2),
        ]);
    }
}
