<?php

namespace Tests\Feature;

use App\Models\Bundle;
use App\Models\ClientUser;
use App\Models\Order;
use App\Models\Product;
use App\Services\Reports;
use Database\Seeders\ConsentDocumentSeeder;
use Database\Seeders\DefaultFormTemplateSeeder;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PackagesTest extends TestCase
{
    private ClientUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ConsentDocumentSeeder::class, ProductCatalogSeeder::class, DefaultFormTemplateSeeder::class]);
        Notification::fake();
        $this->admin = ClientUser::factory()->create();
        $this->admin->assignRole('Client Administrator');
        $this->actingAs($this->admin, 'client');
    }

    private function ids(array $legacy): array
    {
        return Product::whereIn('legacy_id', $legacy)->pluck('id')->sort()->values()->all();
    }

    private function applicant(array $extra = []): array
    {
        return ['first_name' => 'Jamie', 'last_name' => 'Rivera', 'email' => 'jamie@example.com', 'fill_mode' => 'applicant'] + $extra;
    }

    public function test_client_administrators_create_edit_and_delete_packages(): void
    {
        $this->get('/portal/packages')->assertOk()->assertSee('No Packages Yet');

        $this->post('/portal/packages', ['name' => 'Package A', 'products' => []])->assertSessionHasErrorsIn('newPackage', ['products']);
        $this->post('/portal/packages', ['name' => 'Package A', 'description' => 'Healthcare', 'products' => $this->ids([2, 3, 5])])->assertRedirect('/portal/packages');
        $package = Bundle::where('name', 'Package A')->firstOrFail();
        $this->assertSame($this->admin->company_id, $package->company_id);
        $this->assertTrue($package->isClientMade());
        $this->assertNull($package->bundle_price);
        $this->assertSame($this->ids([2, 3, 5]), $package->products()->pluck('products.id')->sort()->values()->all());
        $this->post('/portal/packages', ['name' => 'Package A', 'products' => $this->ids([5])])->assertSessionHasErrorsIn('newPackage', ['name']);

        $this->get('/portal/packages')->assertOk()->assertSee('Package A')->assertSee('Education Verification')->assertSee('Created by '.$this->admin->name);

        $this->put("/portal/packages/{$package->id}", ['name' => 'Package A+', 'products' => $this->ids([5, 8]), 'is_active' => 1])->assertRedirect();
        $this->assertSame($this->ids([5, 8]), $package->products()->pluck('products.id')->sort()->values()->all());
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'bundle', 'auditable_id' => $package->id, 'event' => 'updated']);

        $this->delete("/portal/packages/{$package->id}")->assertRedirect();
        $this->assertSoftDeleted($package);
    }

    public function test_packages_are_private_to_the_company_and_priced_ones_stay_with_data_at_ease(): void
    {
        $priced = $this->admin->company->bundles()->create(['name' => 'Agreed pack', 'bundle_price' => '30.00', 'is_active' => true]);
        $priced->products()->sync($this->ids([5]));
        $this->put("/portal/packages/{$priced->id}", ['name' => 'Cheaper', 'products' => $this->ids([5])])->assertForbidden();
        $this->get('/portal/packages')->assertSee('price agreed upon with Data At Ease');

        $other = ClientUser::factory()->create();
        $theirs = $other->company->bundles()->create(['name' => 'Theirs', 'is_active' => true]);
        $this->delete("/portal/packages/{$theirs->id}")->assertNotFound();

        $manager = ClientUser::factory()->for($this->admin->company)->create();
        $manager->assignRole('Client Manager');
        $this->actingAs($manager, 'client')->get('/portal/packages')->assertForbidden();
        $this->get('/portal/orders/new')->assertOk()->assertSee('Agreed pack')->assertDontSee('Manage packages');
    }

    public function test_new_order_by_package_or_a_la_carte(): void
    {
        $package = $this->admin->company->bundles()->create(['name' => 'Package A', 'is_active' => true, 'created_by_type' => 'client_user', 'created_by_id' => $this->admin->id]);
        $package->products()->sync($this->ids([2, 3, 5]));

        $this->get('/portal/orders/new')->assertOk()->assertSee('Use a Package')->assertSee('À La Carte')->assertSee('Package A')->assertSee('Manage Packages');

        // Package: its searches only (anything ticked in the other panel is ignored).
        $this->post('/portal/orders', $this->applicant(['search_mode' => 'package']))->assertSessionHasErrors('bundle_id');
        $this->post('/portal/orders', $this->applicant(['search_mode' => 'package', 'bundle_id' => $package->id, 'products' => $this->ids([8])]))->assertRedirect();
        $order = Order::latest('id')->firstOrFail();
        $this->assertSame($package->id, $order->bundle_id);
        $this->assertSame($this->ids([2, 3, 5]), $order->searches()->pluck('product_id')->sort()->values()->all());

        // À la carte: the ticked searches, no package.
        $this->post('/portal/orders', $this->applicant(['search_mode' => 'a_la_carte', 'bundle_id' => $package->id]))->assertSessionHasErrors('products');
        $this->post('/portal/orders', $this->applicant(['search_mode' => 'a_la_carte', 'bundle_id' => $package->id, 'products' => $this->ids([8, 18])]))->assertRedirect();
        $order = Order::latest('id')->firstOrFail();
        $this->assertNull($order->bundle_id);
        $this->assertSame($this->ids([8, 18]), $order->searches()->pluck('product_id')->sort()->values()->all());
    }

    public function test_package_is_shown_on_reports_only_when_it_was_chosen(): void
    {
        $package = $this->admin->company->bundles()->create(['name' => 'Standard Package 1', 'is_active' => true]);
        $package->products()->sync($this->ids([5, 8]));

        $this->post('/portal/orders', $this->applicant(['search_mode' => 'package', 'bundle_id' => $package->id]));
        $byPackage = Order::latest('id')->firstOrFail();
        $this->post('/portal/orders', $this->applicant(['search_mode' => 'a_la_carte', 'products' => $this->ids([5, 8])]));
        $alaCarte = Order::latest('id')->firstOrFail();
        $this->assertSame($byPackage->searches()->pluck('product_id')->sort()->values()->all(), $alaCarte->searches()->pluck('product_id')->sort()->values()->all());

        $render = fn (Order $o) => view('reports.full', ['order' => $o->fresh(), 'searches' => $o->searches()->with(['product.resultFields', 'results.entry'])->get(),
            'title' => 'Employment Screening Report', 'rightsPages' => [], 'reports' => app(Reports::class), 'generatedAt' => now()])->render();
        $this->assertStringContainsString('Standard Package 1', $render($byPackage));
        $this->assertStringNotContainsString('Standard Package 1', $render($alaCarte));
        $this->get("/portal/orders/{$byPackage->uuid}")->assertSee('Package: Standard Package 1');
        $this->get("/portal/orders/{$alaCarte->uuid}")->assertDontSee('Standard Package 1');

        // Still shown after the package is deleted.
        $package->delete();
        $this->assertStringContainsString('Standard Package 1', $render($byPackage));
    }

    public function test_operations_sees_who_created_each_package(): void
    {
        $this->post('/portal/packages', ['name' => 'Client made', 'products' => $this->ids([5])]);
        $this->app['auth']->forgetGuards();
        $this->signInStaff();
        $this->post("/ops/clients/{$this->admin->company_id}/bundles", ['name' => 'Staff made', 'products' => $this->ids([8])]);
        $this->get("/ops/clients/{$this->admin->company_id}?tab=bundles")->assertOk()
            ->assertSee('Packages')->assertSee('Created by the client ('.$this->admin->name.')')->assertSee('Set up by Data At Ease');
    }

    public function test_team_members_can_be_deactivated_reactivated_and_deleted(): void
    {
        $this->actingAs($this->admin, 'client');
        $manager = ClientUser::factory()->create(['company_id' => $this->admin->company_id, 'is_active' => true]);
        $manager->assignRole('Client Manager');

        $this->get('/portal/team')->assertOk()->assertSee('Deactivate')->assertSee('Delete')
            ->assertSee('Complete access is provided, encompassing both team management and the company profile.', false);
        $this->put("/portal/team/{$manager->id}/access")->assertRedirect();
        $this->assertFalse($manager->fresh()->is_active);
        $this->put("/portal/team/{$manager->id}/access")->assertRedirect();
        $this->assertTrue($manager->fresh()->is_active);
        $this->delete("/portal/team/{$manager->id}")->assertRedirect();
        $this->assertSoftDeleted($manager);
        $this->delete("/portal/team/{$this->admin->id}")->assertForbidden();
        $this->get('/portal/packages')->assertOk()->assertSee('custom-built collection')->assertDontSee('luster');
    }

    public function test_package_picker_lists_each_packages_searches_and_hides_placeholder_descriptions(): void
    {
        $a = $this->admin->company->bundles()->create(['name' => 'Healthcare Hire', 'description' => '-', 'is_active' => true]);
        $a->products()->sync($this->ids([2, 3]));
        $b = $this->admin->company->bundles()->create(['name' => 'Driver Hire', 'description' => 'For drivers', 'is_active' => true]);
        $b->products()->sync($this->ids([5]));

        $html = $this->get('/portal/orders/new')->assertOk()
            ->assertSee('Find a package or a search')->assertSee('2 packages')
            ->assertSee('Healthcare Hire')->assertSee('2 searches')->assertSee('For drivers')->assertDontSee('2 searches · -')
            ->getContent();
        // Each package carries the names of its searches (shown, and used by the filter).
        $names = Product::whereIn('legacy_id', [2, 3])->orderBy('name')->pluck('name')->map(fn ($n) => mb_strtolower($n))->implode(' ');
        $this->assertStringContainsString(e('healthcare hire '), $html);
        foreach (explode(' ', $names) as $word) {
            $this->assertStringContainsString(e($word), $html);
        }

        // Notes for Data At Ease: required for this client when switched on.
        $this->admin->company->update(['settings' => ['order_notes_required' => true] + $this->admin->company->settings]);
        $this->get('/portal/orders/new')->assertSee('Notes for Data At Ease')->assertDontSee('Notes for Data At Ease (Optional)');
        $this->post('/portal/orders', $this->applicant(['search_mode' => 'package', 'bundle_id' => $a->id]))->assertSessionHasErrors('instructions');
        $this->post('/portal/orders', $this->applicant(['search_mode' => 'package', 'bundle_id' => $a->id, 'instructions' => 'Hiring for the night shift.']))->assertSessionHasNoErrors();
    }
}
