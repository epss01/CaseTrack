<?php

namespace App\Support;

use Carbon\CarbonImmutable;

class AlertsCalendar
{
    public static function month(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/\A(?!0000)[0-9]{4}-(0[1-9]|1[0-2])\z/', $value)) {
            return null;
        }

        return CarbonImmutable::parse($value.'-01');
    }

    public static function day(CarbonImmutable $month, mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/\A'.$month->format('Y-m').'-(0[1-9]|[12][0-9]|3[01])\z/', $value)) {
            return null;
        }

        $day = (int) substr($value, -2);

        return $day <= $month->daysInMonth ? $month->day($day) : null;
    }
}
