<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ClientUser;
use App\Models\Product;
use App\Models\ProductCategory;
use Database\Seeders\ConsentDocumentSeeder;
use Database\Seeders\ProductCatalogSeeder;
use Tests\TestCase;

class ProductCategoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ConsentDocumentSeeder::class, ProductCatalogSeeder::class]);
    }

    public function test_only_catalog_managers_reach_the_page(): void
    {
        $this->signInStaff('Operations');
        $this->get('/ops/products/categories')->assertForbidden();
    }

    public function test_add_rename_reorder_and_hide_categories(): void
    {
        $this->signInStaff();
        $this->get('/ops/products/categories')->assertOk()->assertSee('Criminal &amp; civil records', false)->assertSee('System category');

        // Add one; it can be chosen for products.
        $this->post('/ops/products/categories', ['name' => 'Healthcare checks'])->assertRedirect()->assertSessionHas('status');
        $new = ProductCategory::where('name', 'Healthcare checks')->firstOrFail();
        $this->assertSame('healthcare_checks', $new->key);
        $this->post('/ops/products/categories', ['name' => 'Healthcare checks'])->assertSessionHasErrors('name', null, 'newCategory');
        $this->post('/ops/products', ['name' => 'Nursing board check', 'category' => 'healthcare_checks'])->assertRedirect();
        $this->assertSame('Healthcare checks', Product::where('name', 'Nursing board check')->first()->categoryLabel());

        // Rename and move first: the new name shows to clients, in the new order.
        $criminal = ProductCategory::where('key', 'criminal')->first();
        $this->put("/ops/products/categories/{$criminal->id}", ['name' => 'Criminal records', 'sort' => 1, 'is_active' => 1])->assertRedirect();
        $this->assertSame('Criminal records', Product::where('category', 'criminal')->first()->categoryLabel());
        $this->assertSame('criminal', array_key_first(ProductCategory::labels()));
        $this->assertTrue(AuditLog::where('auditable_type', 'product_category')->where('event', 'updated')->exists());

        $client = ClientUser::factory()->create();
        $client->assignRole('Client Administrator');
        $this->actingAs($client, 'client');
        $this->get('/portal/orders/new')->assertOk()->assertSee('Criminal records')->assertDontSee('Criminal &amp; civil records', false);

        // Hidden: no longer offered for products, but existing products keep it.
        $this->signInStaff();
        $credit = ProductCategory::where('key', 'credit')->first();
        $this->put("/ops/products/categories/{$credit->id}", ['name' => 'Credit', 'sort' => $credit->sort, 'is_active' => 0])->assertRedirect();
        $this->post('/ops/products', ['name' => 'Another credit check', 'category' => 'credit'])->assertSessionHasErrors('category');
        $creditProduct = Product::where('category', 'credit')->first();
        $this->get("/ops/products/{$creditProduct->id}?tab=details")->assertOk()->assertSee('<option value="credit" selected', false);
    }

    public function test_delete_only_unused_non_system_categories(): void
    {
        $this->signInStaff();
        $system = ProductCategory::where('key', 'verification')->first();
        $this->delete("/ops/products/categories/{$system->id}")->assertSessionHas('warning');
        $used = ProductCategory::where('key', 'criminal')->first();
        $this->delete("/ops/products/categories/{$used->id}")->assertSessionHas('warning');
        $this->assertSame(2, ProductCategory::whereIn('id', [$system->id, $used->id])->count());

        $this->post('/ops/products/categories', ['name' => 'Temporary']);
        $temp = ProductCategory::where('name', 'Temporary')->first();
        $this->delete("/ops/products/categories/{$temp->id}")->assertSessionHas('status');
        $this->assertNull($temp->fresh());
    }
}
