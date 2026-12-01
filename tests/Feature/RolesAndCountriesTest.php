<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\StaffUser;
use Tests\TestCase;

class RolesAndCountriesTest extends TestCase
{
    public function test_owner_has_every_permission_and_read_only_does_not(): void
    {
        $owner = StaffUser::factory()->create()->assignRole('Owner');
        $viewer = StaffUser::factory()->create()->assignRole('Read-only');

        $this->assertTrue($owner->can('pricing.manage'));
        $this->assertTrue($viewer->can('cases.view'));
        $this->assertFalse($viewer->can('results.edit'));
    }

    public function test_united_states_is_first_in_country_lists(): void
    {
        $this->assertSame('US', Country::forSelect()->first()->code);
        $this->assertGreaterThan(200, Country::count());
    }

    public function test_security_headers_are_sent(): void
    {
        $this->get('/portal/login')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeaderMissing('X-Powered-By-Laravel');

        $this->assertStringContainsString("frame-ancestors 'none'", $this->get('/portal/login')->headers->get('Content-Security-Policy'));
    }
}
