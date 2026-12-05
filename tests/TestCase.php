<?php

namespace Tests;

use App\Models\StaffUser;
use App\Models\SystemSetting;
use App\Support\BusinessDays;
use App\Support\SchemaStatus;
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
        SystemSetting::flushCache();
        BusinessDays::flush();
        SchemaStatus::flush();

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

    /** A hand-drawn signature as the signature pad sends it (PNG data URL). */
    protected function drawnSignature(bool $blank = false): string
    {
        $image = imagecreatetruecolor(600, 180);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        if (! $blank) {
            imagesetthickness($image, 3);
            $ink = imagecolorallocate($image, 17, 24, 39);
            imageline($image, 40, 120, 200, 60, $ink);
            imageline($image, 200, 60, 320, 130, $ink);
            imageline($image, 320, 130, 520, 70, $ink);
        }
        ob_start();
        imagepng($image);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }
}
