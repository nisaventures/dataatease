<?php

namespace Database\Seeders;

use App\Models\ClientUser;
use App\Models\Company;
use App\Models\StaffUser;
use Illuminate\Database\Seeder;

/**
 * Sample accounts for local development and demos only. Never run in
 * production (DatabaseSeeder guards this).
 *
 *   Staff:  owner@dataatease.test   / Demo-Password-2026!   (two-step login set up on first sign-in)
 *   Client: admin@sampleclient.test / Demo-Password-2026!
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'Demo-Password-2026!';

    public function run(): void
    {
        $owner = StaffUser::firstOrCreate(
            ['email' => 'owner@dataatease.test'],
            ['name' => 'Olivia Owner', 'password' => self::PASSWORD, 'is_active' => true],
        );
        $owner->syncRoles(['Owner']);

        $ops = StaffUser::firstOrCreate(
            ['email' => 'ops@dataatease.test'],
            ['name' => 'Oscar Operations', 'password' => self::PASSWORD, 'is_active' => true],
        );
        $ops->syncRoles(['Operations']);

        $company = Company::firstOrCreate(
            ['name' => 'Sample Client Inc.'],
            [
                'email' => 'hr@sampleclient.test', 'phone' => '(404) 555-0100',
                'address_line1' => '100 Peachtree St NW', 'city' => 'Atlanta', 'state' => 'GA',
                'postal_code' => '30303', 'country_code' => 'US', 'max_users' => 3,
            ],
        );

        $admin = ClientUser::firstOrCreate(
            ['email' => 'admin@sampleclient.test'],
            ['company_id' => $company->id, 'name' => 'Alex Admin', 'password' => self::PASSWORD, 'is_active' => true],
        );
        $admin->syncRoles(['Client Administrator']);

        $manager = ClientUser::firstOrCreate(
            ['email' => 'manager@sampleclient.test'],
            ['company_id' => $company->id, 'name' => 'Morgan Manager', 'password' => self::PASSWORD, 'is_active' => true],
        );
        $manager->syncRoles(['Client Manager']);
    }
}
