<?php

namespace Tests;

use App\Models\StaffUser;
use Database\Seeders\CountrySeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([CountrySeeder::class, RoleSeeder::class]);
    }

    /** A signed-in staff member with the given role (two-step login already set up). */
    protected function signInStaff(string $role = 'Owner'): StaffUser
    {
        $staff = StaffUser::factory()->withTwoFactor('JBSWY3DPEHPK3PXP')->create();
        $staff->assignRole($role);
        $this->actingAs($staff, 'staff');

        return $staff;
    }
}
