<?php

namespace Tests\Feature;

use App\Models\ClientUser;
use App\Models\Company;
use App\Models\StaffUser;
use App\Services\TwoFactorService;
use Tests\TestCase;

/**
 * The legacy system let a client session open the Super Admin panel. The new
 * platform keeps the two areas on separate guards.
 */
class AreaIsolationTest extends TestCase
{
    public function test_signed_in_client_cannot_open_the_operations_console(): void
    {
        $client = ClientUser::factory()->create();

        $this->actingAs($client, 'client')->get('/ops')->assertRedirect('/ops/login');
        $this->actingAs($client, 'client')->get('/ops/design-system')->assertRedirect('/ops/login');
    }

    public function test_signed_in_staff_is_not_treated_as_a_client(): void
    {
        $staff = StaffUser::factory()->withTwoFactor(app(TwoFactorService::class)->generateSecret())->create();

        $this->actingAs($staff, 'staff')->get('/portal')->assertRedirect('/portal/login');
    }

    public function test_client_credentials_do_not_work_on_the_staff_login(): void
    {
        $client = ClientUser::factory()->create();

        $this->post('/ops/login', ['email' => $client->email, 'password' => 'Password-123!'])
            ->assertSessionHasErrors('email');
        $this->assertGuest('staff');
    }

    public function test_client_can_sign_in_without_two_factor_when_company_does_not_require_it(): void
    {
        $client = ClientUser::factory()->create();

        $this->post('/portal/login', ['email' => $client->email, 'password' => 'Password-123!'])
            ->assertRedirect('/portal');
        $this->assertAuthenticatedAs($client, 'client');
        $this->get('/portal')->assertOk()->assertSee($client->company->name);
    }

    public function test_company_can_require_two_factor_for_its_users(): void
    {
        $company = Company::factory()->create(['require_two_factor' => true]);
        $client = ClientUser::factory()->for($company)->create();

        $this->post('/portal/login', ['email' => $client->email, 'password' => 'Password-123!'])
            ->assertRedirect('/portal/two-factor/setup');
        $this->assertGuest('client');
    }

    public function test_users_of_a_suspended_company_cannot_sign_in(): void
    {
        $client = ClientUser::factory()->for(Company::factory()->suspended())->create();

        $this->post('/portal/login', ['email' => $client->email, 'password' => 'Password-123!'])
            ->assertSessionHasErrors('email');
        $this->assertGuest('client');
    }
}
