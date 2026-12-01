<?php

namespace Database\Seeders;

use App\Models\Holiday;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * US federal holidays (observed dates) for the business-day counter.
 * Staff maintain later years in the Operations Console.
 */
class HolidaySeeder extends Seeder
{
    public function run(): void
    {
        foreach ([2026, 2027] as $year) {
            foreach (self::federalHolidays($year) as $date => $name) {
                Holiday::updateOrCreate(['date' => $date], ['name' => $name]);
            }
        }
    }

    /** @return array<string, string> observed date (Y-m-d) => name */
    public static function federalHolidays(int $year): array
    {
        $month = fn (int $m) => CarbonImmutable::create($year, $m, 1)->format('F');
        $ordinal = [1 => 'first', 2 => 'second', 3 => 'third', 4 => 'fourth'];
        $nth = fn (int $n, string $day, int $m) => CarbonImmutable::parse("{$ordinal[$n]} {$day} of {$month($m)} {$year}");
        $last = fn (string $day, int $m) => CarbonImmutable::parse("last {$day} of {$month($m)} {$year}");
        $fixed = function (int $month, int $day) use ($year) {
            $date = CarbonImmutable::create($year, $month, $day);

            return match ($date->dayOfWeek) {
                CarbonImmutable::SATURDAY => $date->subDay(),
                CarbonImmutable::SUNDAY => $date->addDay(),
                default => $date,
            };
        };

        $days = [
            [$fixed(1, 1), "New Year's Day"],
            [$nth(3, 'monday', 1), 'Martin Luther King Jr. Day'],
            [$nth(3, 'monday', 2), "Washington's Birthday"],
            [$last('monday', 5), 'Memorial Day'],
            [$fixed(6, 19), 'Juneteenth'],
            [$fixed(7, 4), 'Independence Day'],
            [$nth(1, 'monday', 9), 'Labor Day'],
            [$nth(2, 'monday', 10), 'Columbus Day'],
            [$fixed(11, 11), 'Veterans Day'],
            [$nth(4, 'thursday', 11), 'Thanksgiving Day'],
            [$fixed(12, 25), 'Christmas Day'],
        ];

        return collect($days)->mapWithKeys(fn ($d) => [$d[0]->toDateString() => $d[1]])->all();
    }
}
