<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Bundle;
use App\Models\ClientUser;
use App\Models\Product;
use Database\Seeders\ProductCatalogSeeder;
use Tests\TestCase;

class SignInAsClientTest extends TestCase
{
    private ClientUser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = ClientUser::factory()->create(['name' => 'Pat Lee']);
        $this->client->assignRole('Client Administrator');
        // The client requires two-step login, which Pat has not set up: signing in as Pat still works.
        $this->client->company->forceFill(['require_two_factor' => true])->save();
    }

    private function url(?ClientUser $user = null): string
    {
        $user ??= $this->client;

        return "/ops/clients/{$user->company_id}/users/{$user->id}/sign-in-as";
    }

    public function test_super_admin_works_in_the_portal_as_the_client_and_returns(): void
    {
        $this->seed(ProductCatalogSeeder::class);
        $staff = $this->signInStaff();
        $this->get("/ops/clients/{$this->client->company_id}?tab=users")->assertOk()->assertSee('Sign in as Pat Lee');

        $this->post($this->url(), [])->assertSessionHasErrorsIn('signInAs'.$this->client->id, ['reason']);
        $this->post($this->url(), ['reason' => 'Client asked by phone to set up a package'])->assertRedirect('/portal');

        $started = AuditLog::where('event', 'impersonation_started')->firstOrFail();
        $this->assertSame('Client asked by phone to set up a package', $started->reason);
        $this->assertSame($staff->id, $started->actor_id);

        $this->get('/portal')->assertOk()->assertSee('you are signed in as')->assertSee('Return to Operations Console')->assertDontSee('href="'.route('portal.team.index').'"', false);

        // Work done in the portal is recorded under the staff member.
        $product = Product::query()->value('id');
        $this->post('/portal/packages', ['name' => 'Package A', 'products' => [$product]])->assertRedirect();
        $package = Bundle::where('name', 'Package A')->firstOrFail();
        $this->assertSame($this->client->company_id, $package->company_id);
        $created = AuditLog::where('auditable_type', 'bundle')->where('auditable_id', $package->id)->where('event', 'created')->firstOrFail();
        $this->assertSame('staff', $created->actor_type);
        $this->assertSame("{$staff->name} (signed in as Pat Lee)", $created->actor_name);

        // Account security stays with the user.
        $this->get('/portal/team')->assertRedirect('/portal');
        $this->get('/portal/two-factor/setup')->assertRedirect('/portal');
        $this->assertNull($this->client->fresh()->last_login_at);

        // Sign out returns to the Operations Console; the staff session stays.
        $this->post('/portal/logout')->assertRedirect("/ops/clients/{$this->client->company_id}?tab=users");
        $this->assertTrue(AuditLog::where('event', 'impersonation_ended')->exists());
        $this->get('/portal')->assertRedirect('/portal/login');
        $this->get('/ops')->assertOk();
    }

    public function test_sign_in_from_the_client_header_and_from_the_read_only_preview(): void
    {
        $this->signInStaff();
        $company = $this->client->company_id;
        $this->get("/ops/clients/{$company}")->assertOk()->assertSee('Sign In As Client')->assertSee('Read-Only Preview');
        $this->get("/ops/clients/{$company}?sign-in=1")->assertSee('data-open-on-load', false);

        $this->post("/ops/clients/{$company}/sign-in-as", ['user_id' => $this->client->id])->assertSessionHasErrorsIn('signInAs', ['reason']);
        $other = ClientUser::factory()->create();
        $this->post("/ops/clients/{$company}/sign-in-as", ['user_id' => $other->id, 'reason' => 'Wrong company'])->assertNotFound();

        $this->post("/ops/clients/{$company}/sign-in-as", ['user_id' => $this->client->id, 'reason' => 'Client called to order'])->assertRedirect('/portal');
        $this->get('/portal')->assertOk()->assertSee('you are signed in as');
        $this->assertSame('Client called to order', AuditLog::where('event', 'impersonation_started')->value('reason'));

        // The read-only preview points to the same sign-in (checked last: the preview shares view data for the rest of the test).
        $this->post('/portal/logout');
        $this->get("/ops/clients/{$company}/view-as")->assertOk()->assertSee('Sign in as this client to make changes');
    }

    public function test_staff_without_the_permission_keep_the_read_only_view(): void
    {
        $this->signInStaff('Operations');
        $this->get("/ops/clients/{$this->client->company_id}")->assertDontSee('Sign in as client');
        $this->post("/ops/clients/{$this->client->company_id}/sign-in-as", ['user_id' => $this->client->id, 'reason' => 'Trying it'])->assertForbidden();
    }

    public function test_the_session_ends_after_an_hour(): void
    {
        $this->signInStaff();
        $this->post($this->url(), ['reason' => 'Place orders for the client'])->assertRedirect('/portal');
        $this->get('/portal')->assertOk();

        $this->travel(61)->minutes();
        $this->get('/portal/orders')->assertRedirect("/ops/clients/{$this->client->company_id}?tab=users");
        $this->assertSame(['how' => 'expired'], AuditLog::where('event', 'impersonation_ended')->firstOrFail()->new_values);
        $this->get('/portal')->assertRedirect('/portal/login');
    }

    public function test_only_super_admin_and_only_for_that_clients_active_users(): void
    {
        $this->signInStaff('Operations');
        $this->post($this->url(), ['reason' => 'Trying it out'])->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->signInStaff();
        $other = ClientUser::factory()->create();
        $this->post("/ops/clients/{$this->client->company_id}/users/{$other->id}/sign-in-as", ['reason' => 'Wrong company'])->assertNotFound();

        $this->client->update(['is_active' => false]);
        $this->post($this->url(), ['reason' => 'Inactive user'])->assertSessionHas('warning');
        $this->get('/portal')->assertRedirect('/portal/login');
    }

    public function test_signing_in_from_the_dashboard_returns_to_the_dashboard(): void
    {
        $staff = $this->signInStaff();
        $company = $this->client->company_id;
        $dashboard = url('/ops');
        $link = route('ops.clients.show', [$company, 'sign-in' => 1, 'return' => $dashboard]);
        $this->get('/ops')->assertSee(e($link), false);

        // Closing the popup goes back to the dashboard; the sign-in remembers it too.
        $this->get($link)->assertSee('data-close-href="'.$dashboard.'"', false)->assertSee('name="return" value="'.$dashboard.'"', false);
        $this->post("/ops/clients/{$company}/sign-in-as", ['user_id' => $this->client->id, 'reason' => 'Client called to order', 'return' => $dashboard])->assertRedirect('/portal');
        $this->post(route('portal.impersonation.end'))->assertRedirect($dashboard);

        $this->app['auth']->forgetGuards();
        $this->actingAs($staff, 'staff');

        // Started on the client page: closing does nothing special, and returning comes back to that page.
        $here = url("/ops/clients/{$company}");
        $this->get($here.'?sign-in=1')->assertDontSee('data-close-href', false)->assertSee('name="return" value="'.$here.'"', false);
        $this->post("/ops/clients/{$company}/sign-in-as", ['user_id' => $this->client->id, 'reason' => 'Client called to order', 'return' => $here])->assertSessionHasNoErrors()->assertRedirect('/portal');
        $this->post('/portal/logout')->assertRedirect($here);

        $this->app['auth']->forgetGuards();
        $this->actingAs($staff, 'staff');

        // Another site is never a return address.
        $this->get(route('ops.clients.show', [$company, 'sign-in' => 1, 'return' => 'https://example.com/ops']))->assertDontSee('https://example.com/ops');
        $this->post("/ops/clients/{$company}/sign-in-as", ['user_id' => $this->client->id, 'reason' => 'Client called to order', 'return' => 'https://example.com/ops']);
        $this->post(route('portal.impersonation.end'))->assertRedirect("/ops/clients/{$company}?tab=users");
    }
}
