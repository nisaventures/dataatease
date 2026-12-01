<?php

namespace Database\Seeders;

use App\Support\Setup\RoleSynchronizer;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(RoleSynchronizer $roles): void
    {
        $roles->sync();
    }
}
