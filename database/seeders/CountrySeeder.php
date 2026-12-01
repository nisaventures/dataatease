<?php

namespace Database\Seeders;

use App\Models\Country;
use Illuminate\Database\Seeder;
use Symfony\Component\Intl\Countries;

/**
 * Seeds every ISO 3166 country. The United States is pinned to the top of
 * all country drop-downs (requirement AX-13).
 */
class CountrySeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $rows = collect(Countries::getNames('en'))
            ->map(fn (string $name, string $code) => [
                'code' => $code,
                'name' => $name,
                'sort_priority' => $code === 'US' ? 0 : 1000,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->values()
            ->all();

        Country::upsert($rows, ['code'], ['name', 'updated_at']);
        Country::whereKey('US')->update(['sort_priority' => 0, 'phone_prefix' => '+1']);
    }
}
