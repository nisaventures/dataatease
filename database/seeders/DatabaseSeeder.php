<?php

namespace Database\Seeders;

use App\Support\Audit;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Audit::withoutAuditing(function () {
            $this->call([
                CountrySeeder::class, RoleSeeder::class, ConsentDocumentSeeder::class,
                ProductCatalogSeeder::class, DefaultFormTemplateSeeder::class, HolidaySeeder::class,
                PostalCodeSeeder::class, SchoolSeeder::class,
            ]);

            if (app()->environment(['local', 'testing', 'demo'])) {
                $this->call(DemoSeeder::class);
            }
        });
    }
}
