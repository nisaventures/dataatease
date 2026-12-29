<?php

namespace App\Support;

use App\Models\Holiday;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;

/**
 * Business days between two moments in Atlanta time, excluding weekends and
 * the holidays in the holiday calendar. The day the clock starts counts as 0;
 * each following working day adds one.
 */
final class BusinessDays
{
    /** @var array<string, true>|null */
    private static ?array $holidays = null;

    public static function between(DateTimeInterface $start, DateTimeInterface $end): int
    {
        $tz = config('app.timezone');
        $day = CarbonImmutable::instance($start)->setTimezone($tz)->startOfDay();
        $last = CarbonImmutable::instance($end)->setTimezone($tz)->startOfDay();
        $holidays = self::holidays();
        $count = 0;

        while ($day->lt($last)) {
            $day = $day->addDay();
            if (! $day->isWeekend() && ! isset($holidays[$day->toDateString()])) {
                $count++;
            }
        }

        return $count;
    }

    public static function isHoliday(CarbonInterface $day): bool
    {
        return isset(self::holidays()[$day->toDateString()]);
    }

    /** @return array<string, true> */
    private static function holidays(): array
    {
        return self::$holidays ??= array_fill_keys(Holiday::query()->pluck('date')->map(fn ($d) => $d->toDateString())->all(), true);
    }

    public static function flush(): void
    {
        self::$holidays = null;
    }
}
