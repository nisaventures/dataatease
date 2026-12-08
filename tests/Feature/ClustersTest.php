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

class ClustersTest extends TestCase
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

    public function test_client_administrators_create_edit_and_delete_clusters(): void
    {
        $this->get('/portal/clusters')->assertOk()->assertSee('No clusters yet');

        $this->post('/portal/clusters', ['name' => 'Cluster A', 'products' => []])->assertSessionHasErrorsIn('newCluster', ['products']);
        $this->post('/portal/clusters', ['name' => 'Cluster A', 'description' => 'Healthcare', 'products' => $this->ids([2, 3, 5])])->assertRedirect('/portal/clusters');
        $cluster = Bundle::where('name', 'Cluster A')->firstOrFail();
        $this->assertSame($this->admin->company_id, $cluster->company_id);
        $this->assertTrue($cluster->isClientMade());
        $this->assertNull($cluster->bundle_price);
        $this->assertSame($this->ids([2, 3, 5]), $cluster->products()->pluck('products.id')->sort()->values()->all());
        $this->post('/portal/clusters', ['name' => 'Cluster A', 'products' => $this->ids([5])])->assertSessionHasErrorsIn('newCluster', ['name']);

        $this->get('/portal/clusters')->assertOk()->assertSee('Cluster A')->assertSee('Education verification')->assertSee('Created by '.$this->admin->name);

        $this->put("/portal/clusters/{$cluster->id}", ['name' => 'Cluster A+', 'products' => $this->ids([5, 8]), 'is_active' => 1])->assertRedirect();
        $this->assertSame($this->ids([5, 8]), $cluster->products()->pluck('products.id')->sort()->values()->all());
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'bundle', 'auditable_id' => $cluster->id, 'event' => 'updated']);

        $this->delete("/portal/clusters/{$cluster->id}")->assertRedirect();
        $this->assertSoftDeleted($cluster);
    }

    public function test_clusters_are_private_to_the_company_and_priced_ones_stay_with_data_at_ease(): void
    {
        $priced = $this->admin->company->bundles()->create(['name' => 'Agreed pack', 'bundle_price' => '30.00', 'is_active' => true]);
        $priced->products()->sync($this->ids([5]));
        $this->put("/portal/clusters/{$priced->id}", ['name' => 'Cheaper', 'products' => $this->ids([5])])->assertForbidden();
        $this->get('/portal/clusters')->assertSee('price agreed upon with Data At Ease');

        $other = ClientUser::factory()->create();
        $theirs = $other->company->bundles()->create(['name' => 'Theirs', 'is_active' => true]);
        $this->delete("/portal/clusters/{$theirs->id}")->assertNotFound();

        $manager = ClientUser::factory()->for($this->admin->company)->create();
        $manager->assignRole('Client Manager');
        $this->actingAs($manager, 'client')->get('/portal/clusters')->assertForbidden();
        $this->get('/portal/orders/new')->assertOk()->assertSee('Agreed pack')->assertDontSee('Manage clusters');
    }

    public function test_new_order_by_cluster_or_a_la_carte(): void
    {
        $cluster = $this->admin->company->bundles()->create(['name' => 'Cluster A', 'is_active' => true, 'created_by_type' => 'client_user', 'created_by_id' => $this->admin->id]);
        $cluster->products()->sync($this->ids([2, 3, 5]));

        $this->get('/portal/orders/new')->assertOk()->assertSee('Use a cluster')->assertSee('À la carte')->assertSee('Cluster A')->assertSee('Manage clusters');

        // Cluster: its searches only (anything ticked in the other panel is ignored).
        $this->post('/portal/orders', $this->applicant(['search_mode' => 'cluster']))->assertSessionHasErrors('bundle_id');
        $this->post('/portal/orders', $this->applicant(['search_mode' => 'cluster', 'bundle_id' => $cluster->id, 'products' => $this->ids([8])]))->assertRedirect();
        $order = Order::latest('id')->firstOrFail();
        $this->assertSame($cluster->id, $order->bundle_id);
        $this->assertSame($this->ids([2, 3, 5]), $order->searches()->pluck('product_id')->sort()->values()->all());

        // À la carte: the ticked searches, no cluster.
        $this->post('/portal/orders', $this->applicant(['search_mode' => 'a_la_carte', 'bundle_id' => $cluster->id]))->assertSessionHasErrors('products');
        $this->post('/portal/orders', $this->applicant(['search_mode' => 'a_la_carte', 'bundle_id' => $cluster->id, 'products' => $this->ids([8, 18])]))->assertRedirect();
        $order = Order::latest('id')->firstOrFail();
        $this->assertNull($order->bundle_id);
        $this->assertSame($this->ids([8, 18]), $order->searches()->pluck('product_id')->sort()->values()->all());
    }

    public function test_cluster_is_shown_on_reports_only_when_it_was_chosen(): void
    {
        $cluster = $this->admin->company->bundles()->create(['name' => 'Standard Package 1', 'is_active' => true]);
        $cluster->products()->sync($this->ids([5, 8]));

        $this->post('/portal/orders', $this->applicant(['search_mode' => 'cluster', 'bundle_id' => $cluster->id]));
        $byCluster = Order::latest('id')->firstOrFail();
        $this->post('/portal/orders', $this->applicant(['search_mode' => 'a_la_carte', 'products' => $this->ids([5, 8])]));
        $alaCarte = Order::latest('id')->firstOrFail();
        $this->assertSame($byCluster->searches()->pluck('product_id')->sort()->values()->all(), $alaCarte->searches()->pluck('product_id')->sort()->values()->all());

        $render = fn (Order $o) => view('reports.full', ['order' => $o->fresh(), 'searches' => $o->searches()->with(['product.resultFields', 'results.entry'])->get(),
            'title' => 'Background screening report', 'rightsPages' => [], 'reports' => app(Reports::class), 'generatedAt' => now()])->render();
        $this->assertStringContainsString('Standard Package 1', $render($byCluster));
        $this->assertStringNotContainsString('Standard Package 1', $render($alaCarte));
        $this->get("/portal/orders/{$byCluster->uuid}")->assertSee('cluster Standard Package 1');
        $this->get("/portal/orders/{$alaCarte->uuid}")->assertDontSee('Standard Package 1');

        // Still shown after the cluster is deleted.
        $cluster->delete();
        $this->assertStringContainsString('Standard Package 1', $render($byCluster));
    }

    public function test_operations_sees_who_created_each_cluster(): void
    {
        $this->post('/portal/clusters', ['name' => 'Client made', 'products' => $this->ids([5])]);
        $this->app['auth']->forgetGuards();
        $this->signInStaff();
        $this->post("/ops/clients/{$this->admin->company_id}/bundles", ['name' => 'Staff made', 'products' => $this->ids([8])]);
        $this->get("/ops/clients/{$this->admin->company_id}?tab=bundles")->assertOk()
            ->assertSee('Clusters')->assertSee('Created by the client ('.$this->admin->name.')')->assertSee('Set up by Data At Ease');
    }
}
