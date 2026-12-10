<?php

namespace App\Modules\Tally\Support;

use Illuminate\Support\Carbon;

/**
 * The only cron subset the desktop and web clients may configure: "HH MM * * *".
 * Anything else is treated as unsupported so a schedule never silently drifts.
 */
final class ScheduleCalculator
{
    public static function isValid(string $cron): bool
    {
        $parts = preg_split('/\s+/', trim($cron)) ?: [];

        if (count($parts) !== 5) {
            return false;
        }

        if (! ctype_digit($parts[0]) || ! ctype_digit($parts[1])) {
            return false;
        }

        if ($parts[2] !== '*' || $parts[3] !== '*' || $parts[4] !== '*') {
            return false;
        }

        $hour = (int) $parts[0];
        $minute = (int) $parts[1];

        return $hour >= 0 && $hour <= 23 && $minute >= 0 && $minute <= 59;
    }

    public static function nextRun(string $cron, string $timezone, ?Carbon $from = null): Carbon
    {
        $from ??= now($timezone);

        if (! self::isValid($cron)) {
            return $from->copy()->addDay();
        }

        $parts = preg_split('/\s+/', trim($cron));
        $next = $from->copy()->setTime((int) $parts[0], (int) $parts[1], 0);

        return $next->isPast() ? $next->addDay() : $next;
    }
}
