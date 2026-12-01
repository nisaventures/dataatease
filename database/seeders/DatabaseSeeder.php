<?php

namespace Database\Seeders;

use App\Support\Audit;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Audit::withoutAuditing(function () {
            $this->call([CountrySeeder::class, RoleSeeder::class]);

            if (app()->environment(['local', 'testing', 'demo'])) {
                $this->call(DemoSeeder::class);
            }
        });
    }
}
