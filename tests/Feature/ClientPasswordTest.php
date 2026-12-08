<?php

namespace Tests\Feature;

use App\Http\Controllers\Ops\Clients\ClientUserController;
use App\Models\AuditLog;
use App\Models\ClientUser;
use App\Models\Company;
use App\Notifications\AccountInvitation;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ClientPasswordTest extends TestCase
{
    public function test_super_admin_sets_a_new_password_the_client_can_sign_in_with(): void
    {
        $client = ClientUser::factory()->create(['email' => 'pat@client.test']);
        $client->assignRole('Client Administrator');
        $this->signInStaff();
        $url = "/ops/clients/{$client->company_id}/users/{$client->id}/password";

        $this->put($url, ['new_password' => 'short', 'reason' => 'Client locked out'])->assertSessionHasErrorsIn('password'.$client->id, ['new_password']);
        $this->put($url, ['new_password' => 'Brand-New-Pass-2026!'])->assertSessionHasErrorsIn('password'.$client->id, ['reason']);

        $this->put($url, ['new_password' => 'Brand-New-Pass-2026!', 'reason' => 'Client locked out'])->assertRedirect()
            ->assertSessionHas('new_password', fn ($v) => $v['password'] === 'Brand-New-Pass-2026!');
        $this->get("/ops/clients/{$client->company_id}?tab=users")->assertSee('Brand-New-Pass-2026!');
        $this->get("/ops/clients/{$client->company_id}?tab=users")->assertDontSee('Brand-New-Pass-2026!'); // shown once

        $log = AuditLog::where('event', 'password_set_by_staff')->firstOrFail();
        $this->assertSame('Client locked out', $log->reason);
        $this->assertStringNotContainsString('Brand-New-Pass-2026!', AuditLog::all()->toJson());

        // Generated when left empty.
        $this->put($url, ['reason' => 'Generate one'])->assertSessionHas('new_password');
        $generated = session('new_password')['password'];
        $this->assertSame(16, strlen($generated));
        $this->assertMatchesRegularExpression('/[A-Z]/', $generated);
        $this->assertMatchesRegularExpression('/[a-z]/', $generated);
        $this->assertMatchesRegularExpression('/\d/', $generated);
        $this->assertMatchesRegularExpression('/[^A-Za-z\d]/', $generated);

        $this->app['auth']->forgetGuards();
        $this->post('/portal/login', ['email' => 'pat@client.test', 'password' => $generated])->assertRedirect();
        $this->assertAuthenticatedAs($client->fresh(), 'client');
    }

    public function test_super_admin_adds_a_user_by_invitation_or_with_a_password_set_now(): void
    {
        Notification::fake();
        $company = Company::factory()->create();
        $this->signInStaff();
        $this->get("/ops/clients/{$company->id}?tab=users")->assertOk()
            ->assertSee('Email an invitation to set a password')->assertSee('Set the password now');
        $base = ['name' => 'Pat Lee', 'phone' => '', 'role' => 'Client Administrator'];

        // Manual: no email, shown once, works for sign-in, never in the audit history.
        $this->post("/ops/clients/{$company->id}/users", $base + ['email' => 'short@client.test', 'password_setup' => 'manual', 'initial_password' => 'short'])
            ->assertSessionHasErrors('initial_password');
        $this->post("/ops/clients/{$company->id}/users", $base + ['email' => 'pat@client.test', 'password_setup' => 'manual', 'initial_password' => 'Chosen-By-Staff-2026!'])
            ->assertRedirect()->assertSessionHas('new_password', fn ($v) => $v['password'] === 'Chosen-By-Staff-2026!');
        Notification::assertNothingSent();
        $pat = ClientUser::where('email', 'pat@client.test')->firstOrFail();
        $this->assertTrue($pat->hasRole('Client Administrator'));
        $this->assertTrue(AuditLog::where('event', 'user_created_with_password')->where('auditable_id', $pat->id)->exists());
        $this->assertStringNotContainsString('Chosen-By-Staff-2026!', AuditLog::all()->toJson());

        // Manual with the box left empty: a strong password is generated.
        $this->post("/ops/clients/{$company->id}/users", $base + ['email' => 'gen@client.test', 'password_setup' => 'manual'])
            ->assertSessionHas('new_password', fn ($v) => strlen($v['password']) === 16);

        // Invitation (the default): an email goes out and no password is shown.
        $this->post("/ops/clients/{$company->id}/users", $base + ['email' => 'inv@client.test', 'password_setup' => 'invite'])
            ->assertRedirect()->assertSessionMissing('new_password');
        Notification::assertSentTo(ClientUser::where('email', 'inv@client.test')->first(), AccountInvitation::class);

        $this->app['auth']->forgetGuards();
        $this->post('/portal/login', ['email' => 'pat@client.test', 'password' => 'Chosen-By-Staff-2026!'])->assertRedirect();
        $this->assertAuthenticatedAs($pat->fresh(), 'client');
    }

    public function test_only_staff_who_manage_clients_can_set_passwords(): void
    {
        $client = ClientUser::factory()->create();
        $this->signInStaff('Operations');
        $this->put("/ops/clients/{$client->company_id}/users/{$client->id}/password", ['reason' => 'Try it'])->assertForbidden();
        $this->assertNotEmpty(ClientUserController::generatePassword());
    }

    public function test_client_login_page_texts(): void
    {
        $this->get('/portal/login')->assertOk()
            ->assertDontSee('Order checks, follow every search')->assertDontSee('Sign in to order and track background checks')
            ->assertDontSee('Secure sign-in')->assertSee('© 2020 Data At Ease');
    }
}
