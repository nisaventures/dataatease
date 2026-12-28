<?php

namespace Tests\Feature;

use App\Http\Controllers\Ops\Clients\ClientController;
use App\Models\AuditLog;
use App\Models\ClientUser;
use App\Models\Company;
use App\Models\Product;
use App\Notifications\AccountInvitation;
use Database\Seeders\ConsentDocumentSeeder;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ClientsModuleTest extends TestCase
{
    public function test_staff_can_list_search_and_open_clients(): void
    {
        $this->signInStaff('Read-only');
        Company::factory()->create(['name' => 'Acme Health']);
        Company::factory()->create(['name' => 'Globex']);

        $this->get('/ops/clients?q=acme')->assertOk()->assertSee('Acme Health')->assertDontSee('Globex');

        foreach (array_keys(ClientController::TABS) as $tab) {
            $this->get('/ops/clients/'.Company::first()->id.'?tab='.$tab)->assertOk();
        }
    }

    public function test_read_only_staff_cannot_change_clients(): void
    {
        $this->signInStaff('Read-only');
        $company = Company::factory()->create();

        $this->get('/ops/clients/create')->assertForbidden();
        $this->put("/ops/clients/{$company->id}", ['name' => 'Changed', 'country_code' => 'US'])->assertForbidden();
        $this->get("/ops/clients/{$company->id}/view-as")->assertForbidden();
    }

    public function test_clients_area_is_not_reachable_with_a_client_session(): void
    {
        $client = ClientUser::factory()->create();

        $this->actingAs($client, 'client')->get('/ops/clients')->assertRedirect('/ops/login');
    }

    public function test_owner_creates_a_client_and_invites_a_user_within_the_limit(): void
    {
        Notification::fake();
        $this->signInStaff();

        $this->post('/ops/clients', ['name' => 'New Client', 'country_code' => 'US', 'max_users' => 1])
            ->assertRedirect();
        $company = Company::where('name', 'New Client')->firstOrFail();

        $this->post("/ops/clients/{$company->id}/users", ['name' => 'Ann', 'email' => 'ANN@example.com', 'role' => 'Client Administrator'])
            ->assertRedirect();
        $user = ClientUser::where('email', 'ann@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole('Client Administrator'));
        Notification::assertSentTo($user, AccountInvitation::class);

        // The limit of one active user is reached.
        $this->post("/ops/clients/{$company->id}/users", ['name' => 'Bob', 'email' => 'bob@example.com', 'role' => 'Client Manager'])
            ->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('client_users', ['email' => 'bob@example.com']);
    }

    public function test_settings_change_requires_a_reason_and_is_audited(): void
    {
        $this->signInStaff();
        $company = Company::factory()->create();

        $payload = ['status' => 'suspended', 'max_users' => 5, 'require_two_factor' => 1, 'notify' => ['notify_report_reopened' => 1]];

        $this->put("/ops/clients/{$company->id}/settings", $payload)->assertSessionHasErrors('reason');

        $this->put("/ops/clients/{$company->id}/settings", $payload + ['reason' => 'Contract on hold'])->assertRedirect();
        $company->refresh();
        $this->assertSame('suspended', $company->status);
        $this->assertTrue($company->require_two_factor);
        $this->assertTrue($company->setting('notify_report_reopened'));
        $this->assertFalse($company->setting('notify_order_completed'));
        $this->assertSame('Contract on hold', AuditLog::where('auditable_type', 'company')->where('event', 'updated')->latest('id')->value('reason'));
    }

    public function test_notes_for_data_at_ease_can_be_made_required_per_client(): void
    {
        $this->signInStaff();
        $this->get('/ops/clients/create')->assertOk()->assertSee('Notes for Data At Ease on New Orders');
        $this->post('/ops/clients', ['name' => 'Notes Required Inc.', 'email' => 'ops@notes.test', 'country_code' => 'US', 'max_users' => 3, 'order_notes' => 'required'])->assertRedirect();
        $company = Company::where('name', 'Notes Required Inc.')->firstOrFail();
        $this->assertTrue($company->setting('order_notes_required'));

        $this->put("/ops/clients/{$company->id}/settings", ['status' => 'active', 'max_users' => 3, 'order_notes' => 'optional', 'reason' => 'Client asked'])->assertRedirect();
        $this->assertFalse($company->fresh()->setting('order_notes_required'));
        $this->get("/ops/clients/{$company->id}?tab=settings")->assertSee('Notes for Data At Ease on New Orders');
    }

    public function test_client_prices_override_standard_prices_with_a_reason(): void
    {
        $this->seed([ConsentDocumentSeeder::class, ProductCatalogSeeder::class]);
        $this->signInStaff('Billing');
        $company = Company::factory()->create();
        $product = Product::where('legacy_id', 5)->firstOrFail();
        $product->update(['standard_price' => 9]);

        $this->put("/ops/clients/{$company->id}/pricing", ['prices' => [$product->id => '7.50'], 'reason' => 'Volume discount'])->assertRedirect();
        $this->assertSame('7.50', $product->fresh()->priceFor($company));
        $this->assertSame('Volume discount', AuditLog::where('auditable_type', 'client_price')->latest('id')->value('reason'));

        $this->put("/ops/clients/{$company->id}/pricing", ['prices' => [$product->id => ''], 'reason' => 'Back to standard'])->assertRedirect();
        $this->assertSame('9.00', $product->fresh()->priceFor($company));
    }

    public function test_bundles_are_scoped_to_their_client(): void
    {
        $this->seed([ConsentDocumentSeeder::class, ProductCatalogSeeder::class]);
        $this->signInStaff();
        [$a, $b] = Company::factory()->count(2)->create();
        $ids = Product::active()->limit(2)->pluck('id')->all();

        $this->post("/ops/clients/{$a->id}/bundles", ['name' => 'Healthcare pack', 'products' => $ids])->assertRedirect();
        $bundle = $a->bundles()->firstOrFail();
        $this->assertCount(2, $bundle->products);

        // A bundle of client A cannot be reached through client B's URL.
        $this->delete("/ops/clients/{$b->id}/bundles/{$bundle->id}")->assertNotFound();

        $retired = Product::where('status', 'retired')->value('id');
        $this->post("/ops/clients/{$a->id}/bundles", ['name' => 'Bad', 'products' => [$retired]])->assertSessionHasErrors('products.0');
    }

    public function test_view_as_client_is_read_only_and_audited(): void
    {
        $this->signInStaff();
        $company = Company::factory()->create(['name' => 'Preview Co']);

        $this->get("/ops/clients/{$company->id}/view-as")
            ->assertOk()
            ->assertSee('Read-only preview')
            ->assertSee('Preview Co')
            ->assertSee('data-preview-mode', false);

        $this->assertGuest('client');
        $this->assertDatabaseHas('audit_logs', ['event' => 'client_portal_previewed', 'company_id' => $company->id]);
    }

    public function test_two_factor_reset_for_a_client_user_needs_a_reason(): void
    {
        $this->signInStaff();
        $user = ClientUser::factory()->withTwoFactor('JBSWY3DPEHPK3PXP')->create();

        $this->post("/ops/clients/{$user->company_id}/users/{$user->id}/two-factor-reset")->assertSessionHasErrors('reason');
        $this->post("/ops/clients/{$user->company_id}/users/{$user->id}/two-factor-reset", ['reason' => 'Lost phone, identity checked by call'])->assertRedirect();
        $this->assertNull($user->fresh()->two_factor_confirmed_at);
    }
}
