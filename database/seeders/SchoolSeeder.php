<?php

namespace Database\Seeders;

use App\Models\School;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Loads the built-in school list from database/data/schools.tsv.gz
 * (kind, name, city, state, country). Sources are listed in database/data/README.md.
 */
class SchoolSeeder extends Seeder
{
    public function run(): void
    {
        $file = database_path('data/schools.tsv.gz');
        if (! is_file($file) || School::query()->exists()) {
            return;
        }

        $rows = [];
        foreach (gzfile($file) as $line) {
            [$kind, $name, $city, $state, $country] = array_pad(explode("\t", rtrim($line, "\r\n")), 5, '');
            if ($name === '' || strlen($country) !== 2) {
                continue;
            }
            $rows[] = [
                'kind' => $kind, 'name' => mb_substr($name, 0, 255), 'city' => $city ?: null, 'state' => $state ?: null,
                'country_code' => $country, 'search' => School::searchText($name, $city, $state),
            ];

            if (count($rows) === 1000) {
                DB::table('schools')->insert($rows);
                $rows = [];
            }
        }
        if ($rows) {
            DB::table('schools')->insert($rows);
        }
    }
}
