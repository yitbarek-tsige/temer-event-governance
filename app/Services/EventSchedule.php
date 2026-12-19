<?php

namespace App\Services;

use Carbon\CarbonImmutable;

class EventSchedule
{
    public const FREQUENCIES = ['daily', 'weekly', 'biweekly', 'monthly'];

    public static function isWithinMaximumRange(string $startDate, string $endDate): bool
    {
        if (! self::isValidDate($startDate) || ! self::isValidDate($endDate)) {
            return false;
        }

        return CarbonImmutable::parse($endDate)->lessThanOrEqualTo(
            CarbonImmutable::parse($startDate)->addMonthsNoOverflow(3)
        );
    }

    /**
     * @return array<int, string>
     */
    public static function occurrences(string $startDate, string $endDate, string $frequency): array
    {
        if (! in_array($frequency, self::FREQUENCIES, true)
            || ! self::isValidDate($startDate)
            || ! self::isValidDate($endDate)) {
            return [];
        }

        $start = CarbonImmutable::parse($startDate);
        $end = CarbonImmutable::parse($endDate);
        if ($end->lessThan($start) || ! self::isWithinMaximumRange($startDate, $endDate)) {
            return [];
        }

        $dates = [];
        for ($index = 0; ; $index++) {
            $date = match ($frequency) {
                'daily' => $start->addDays($index),
                'weekly' => $start->addWeeks($index),
                'biweekly' => $start->addWeeks($index * 2),
                'monthly' => $start->addMonthsNoOverflow($index),
            };

            if ($date->greaterThan($end)) {
                break;
            }

            $dates[] = $date->toDateString();
        }

        return $dates;
    }

    private static function isValidDate(string $date): bool
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return checkdate($month, $day, $year);
    }
}
