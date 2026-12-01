<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Product;
use Database\Seeders\ConsentDocumentSeeder;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ProductCatalogueTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ConsentDocumentSeeder::class, ProductCatalogSeeder::class]);
    }

    public function test_seeded_catalogue_matches_the_legacy_products(): void
    {
        $this->assertSame(67, Product::count());
        $this->assertSame(3, Product::where('status', 'retired')->count());
        $this->assertSame(2, Product::where('legacy_id', 1)->first()->requirements->first()->min_entries);
        $this->assertTrue(Product::where('legacy_id', 3)->first()->per_entry);
        $this->assertTrue(Product::where('legacy_id', 5)->first()->resultFields()->where('is_record_flag', true)->exists());
        $this->assertTrue(Product::where('legacy_id', 58)->first()->consents()->where('key', 'credit_authorization')->exists());
    }

    public function test_only_catalogue_managers_reach_products(): void
    {
        $this->signInStaff('Operations');
        $this->get('/ops/products')->assertForbidden();
    }

    public function test_every_product_page_renders(): void
    {
        $this->signInStaff();
        $product = Product::where('legacy_id', 3)->first();

        $this->get('/ops/products?status=all')->assertOk()->assertSee('Employment verification');
        foreach (['details', 'applicant', 'results', 'history'] as $tab) {
            $this->get("/ops/products/{$product->id}?tab={$tab}")->assertOk();
        }
        $this->get('/ops/products/create')->assertOk();
    }

    public function test_new_product_starts_as_draft_and_activation_needs_a_reason(): void
    {
        $this->signInStaff();

        $this->post('/ops/products', ['name' => 'Global media search', 'category' => 'other'])->assertRedirect();
        $product = Product::where('name', 'Global media search')->firstOrFail();
        $this->assertSame('draft', $product->status);
        $this->assertSame(3, $product->resultFields()->count());

        $this->put("/ops/products/{$product->id}/status", ['status' => 'active'])->assertSessionHasErrors('reason');
        $this->put("/ops/products/{$product->id}/status", ['status' => 'active', 'reason' => 'Launched for healthcare clients'])->assertRedirect();
        $this->assertSame('active', $product->fresh()->status);
    }

    public function test_changing_the_standard_price_requires_a_reason(): void
    {
        $this->signInStaff();
        $product = Product::where('legacy_id', 8)->first();
        $payload = ['name' => $product->name, 'category' => $product->category, 'standard_price' => '6.00'];

        $this->put("/ops/products/{$product->id}", $payload)->assertSessionHasErrors('reason');
        $this->put("/ops/products/{$product->id}", $payload + ['reason' => '2027 price list'])->assertRedirect();

        $this->assertSame('6.00', $product->fresh()->standard_price);
        $this->assertSame('2027 price list', AuditLog::where('auditable_type', 'product')->where('auditable_id', $product->id)->latest('id')->value('reason'));

        // Editing the description alone does not need a reason.
        $this->put("/ops/products/{$product->id}", $payload + ['description' => 'Sanctions list search'])->assertSessionHasNoErrors();
    }

    public function test_requirements_and_result_fields_are_configurable(): void
    {
        $this->signInStaff();
        $product = Product::where('legacy_id', 18)->first();

        $this->put("/ops/products/{$product->id}/requirements", ['sections' => [
            'address_history' => ['enabled' => 1, 'min_entries' => 1, 'years_history' => 7],
        ]])->assertRedirect();
        $this->assertSame(7, $product->requirements()->where('section_key', 'address_history')->value('years_history'));

        $this->post("/ops/products/{$product->id}/fields", ['label' => 'Court name', 'type' => 'text', 'is_record_flag' => 1])->assertRedirect();
        $field = $product->resultFields()->where('key', 'court_name')->firstOrFail();
        $this->assertFalse($field->is_record_flag, 'Only yes/no fields can be the record flag.');

        $this->post("/ops/products/{$product->id}/fields/{$field->id}/move", ['direction' => 'up'])->assertRedirect();
        $this->assertSame('court_name', $product->resultFields()->get()->get(2)->key);

        $this->post("/ops/products/{$product->id}/fields", ['label' => 'Disposition', 'type' => 'select'])->assertSessionHasErrors('options');

        // A field of another product cannot be reached through this product's URL.
        $other = Product::where('legacy_id', 19)->first()->resultFields()->first();
        $this->delete("/ops/products/{$product->id}/fields/{$other->id}")->assertNotFound();
    }

    public function test_products_are_retired_never_deleted(): void
    {
        $this->signInStaff();
        $product = Product::where('legacy_id', 7)->first();

        $this->put("/ops/products/{$product->id}/status", ['status' => 'retired', 'reason' => 'Replaced by a combined registry search'])->assertRedirect();
        $this->assertSame('retired', $product->fresh()->status);
        $this->assertFalse(Route::has('ops.products.destroy'));
    }
}
