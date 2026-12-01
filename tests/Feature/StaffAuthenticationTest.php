<?php

namespace Tests\Feature;

use App\Models\StaffUser;
use App\Services\TwoFactorService;
use Tests\TestCase;

class StaffAuthenticationTest extends TestCase
{
    public function test_login_page_is_shown(): void
    {
        $this->get('/ops/login')->assertOk()->assertSee('Operations Console');
    }

    public function test_dashboard_requires_sign_in(): void
    {
        $this->get('/ops')->assertRedirect('/ops/login');
    }

    public function test_wrong_password_is_rejected_and_audited(): void
    {
        $staff = StaffUser::factory()->create();

        $this->post('/ops/login', ['email' => $staff->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest('staff');
        $this->assertDatabaseHas('audit_logs', ['event' => 'login_failed', 'auditable_id' => $staff->id]);
    }

    public function test_staff_without_two_factor_must_enrol_before_signing_in(): void
    {
        $staff = StaffUser::factory()->create();

        $this->post('/ops/login', ['email' => $staff->email, 'password' => 'Password-123!'])
            ->assertRedirect('/ops/two-factor/setup');

        $this->assertGuest('staff');
        $this->get('/ops')->assertRedirect('/ops/login');
    }

    public function test_staff_can_enrol_in_two_factor_and_see_recovery_codes(): void
    {
        $staff = StaffUser::factory()->create();
        $tfa = app(TwoFactorService::class);

        $this->post('/ops/login', ['email' => $staff->email, 'password' => 'Password-123!']);
        $this->get('/ops/two-factor/setup')->assertOk()->assertSee('Set up two-step verification');

        $secret = session('auth.two_factor_setup_secret');
        $this->post('/ops/two-factor/setup', ['code' => $tfa->currentCode($secret)])
            ->assertRedirect('/ops/two-factor/recovery-codes');

        $this->assertAuthenticatedAs($staff->fresh(), 'staff');
        $this->assertTrue($staff->fresh()->hasEnabledTwoFactor());
        $this->assertCount(8, $staff->fresh()->recoveryCodes());
        $this->get('/ops/two-factor/recovery-codes')->assertOk()->assertSee('Save your recovery codes');
    }

    public function test_enrolled_staff_must_enter_a_valid_code(): void
    {
        $tfa = app(TwoFactorService::class);
        $secret = $tfa->generateSecret();
        $staff = StaffUser::factory()->withTwoFactor($secret)->create();

        $this->post('/ops/login', ['email' => $staff->email, 'password' => 'Password-123!'])
            ->assertRedirect('/ops/two-factor/challenge');

        $this->post('/ops/two-factor/challenge', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest('staff');

        $this->post('/ops/two-factor/challenge', ['code' => $tfa->currentCode($secret)])
            ->assertRedirect('/ops');
        $this->assertAuthenticatedAs($staff, 'staff');
        $this->get('/ops')->assertOk()->assertSee('Order pipeline');
    }

    public function test_recovery_code_works_once(): void
    {
        $staff = StaffUser::factory()->withTwoFactor(app(TwoFactorService::class)->generateSecret(), ['AAAAA-BBBBB'])->create();

        $this->post('/ops/login', ['email' => $staff->email, 'password' => 'Password-123!']);
        $this->post('/ops/two-factor/challenge', ['recovery_code' => 'aaaaa-bbbbb'])->assertRedirect('/ops');
        $this->assertSame([], $staff->fresh()->recoveryCodes());
    }

    public function test_inactive_staff_cannot_sign_in(): void
    {
        $staff = StaffUser::factory()->inactive()->create();

        $this->post('/ops/login', ['email' => $staff->email, 'password' => 'Password-123!'])
            ->assertSessionHasErrors('email');
        $this->assertGuest('staff');
    }

    public function test_deactivated_staff_is_signed_out_on_next_request(): void
    {
        $staff = StaffUser::factory()->withTwoFactor(app(TwoFactorService::class)->generateSecret())->create();

        $this->actingAs($staff, 'staff')->get('/ops')->assertOk();

        $staff->update(['is_active' => false]);
        $this->actingAs($staff->fresh(), 'staff')->get('/ops')->assertRedirect('/ops/login');
    }

    public function test_login_is_rate_limited(): void
    {
        $staff = StaffUser::factory()->create();

        foreach (range(1, 5) as $ignored) {
            $this->post('/ops/login', ['email' => $staff->email, 'password' => 'nope']);
        }

        $this->post('/ops/login', ['email' => $staff->email, 'password' => 'nope'])->assertStatus(429);
    }
}
