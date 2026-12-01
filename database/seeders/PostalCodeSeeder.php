<?php

namespace Database\Seeders;

use App\Models\PostalCode;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Loads the built-in US ZIP → city/state table from database/data (GeoNames, CC BY 4.0). */
class PostalCodeSeeder extends Seeder
{
    public function run(): void
    {
        $file = database_path('data/postal-codes-US.tsv.gz');
        if (! is_file($file) || PostalCode::where('country_code', 'US')->exists()) {
            return;
        }

        $rows = [];
        foreach (gzfile($file) as $line) {
            [$zip, $place, $stateCode, $stateName] = array_pad(explode("\t", rtrim($line, "\r\n")), 4, null);
            $rows[] = ['country_code' => 'US', 'postal_code' => $zip, 'place' => $place, 'state_code' => $stateCode ?: null, 'state_name' => $stateName ?: null];

            if (count($rows) === 1000) {
                DB::table('postal_codes')->insert($rows);
                $rows = [];
            }
        }
        if ($rows) {
            DB::table('postal_codes')->insert($rows);
        }
    }
}
