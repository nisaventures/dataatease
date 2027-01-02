<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ClientUser;
use App\Models\Order;
use App\Models\Product;
use App\Notifications\ApplicantFormInvitation;
use Database\Seeders\ConsentDocumentSeeder;
use Database\Seeders\DefaultFormTemplateSeeder;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Round 26: Reorder reuses an earlier order's details; only missing answers and a new signed authorization are needed. */
class ReorderTest extends TestCase
{
    private ClientUser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ConsentDocumentSeeder::class, ProductCatalogSeeder::class, DefaultFormTemplateSeeder::class]);
        Storage::fake('local');
        Notification::fake();
        config(['mail.default' => 'array']);
        $this->client = ClientUser::factory()->create();
        $this->client->assignRole('Client Administrator');
    }

    private function products(int ...$legacy): array
    {
        return Product::whereIn('legacy_id', $legacy)->pluck('id')->all();
    }

    /** An earlier order for Jamie Rivera with employment (product 3) and OIG (5), completed on the applicant's behalf. */
    private function earlierOrder(): Order
    {
        $this->actingAs($this->client, 'client')->post('/portal/orders', [
            'first_name' => 'Jamie', 'last_name' => 'Rivera', 'email' => 'jamie@example.com',
            'products' => $this->products(3, 5), 'fill_mode' => 'client', 'client_reference' => 'HR-77',
        ])->assertSessionHasNoErrors();
        $order = Order::latest('id')->firstOrFail();
        $base = "/portal/orders/{$order->uuid}/form";
        $this->post("{$base}/welcome");
        $this->post("{$base}/personal_details", ['first_name' => 'Jamie', 'last_name' => 'Rivera', 'date_of_birth' => '1990-04-12', 'phone' => '404-555-0101', 'email' => 'jamie@example.com', 'national_id' => '123456789'])->assertSessionHasNoErrors();
        $this->post("{$base}/current_address", ['line1' => '100 Peachtree St NW', 'postal_code' => '30303', 'country_code' => 'US', 'city' => 'Atlanta', 'state' => 'GA'])->assertSessionHasNoErrors();
        $this->post("{$base}/fcra_disclosure", ['acknowledge' => 1]);
        $this->post("{$base}/signed_release/documents", ['category' => 'signed_release', 'file' => UploadedFile::fake()->create('old-release.pdf', 100, 'application/pdf')]);
        $this->post("{$base}/signed_release", ['confirm' => 1]);
        $this->post("{$base}/state_notices", ['acknowledge' => 1]);
        $this->post("{$base}/section_employment/entries", ['employer' => 'Acme', 'position' => 'Nurse', 'line1' => '1 Peachtree St', 'postal_code' => '30303', 'city' => 'Atlanta', 'country_code' => 'US', 'start' => '2020-01', 'may_contact' => 'yes', 'is_current' => '1'])->assertSessionHasNoErrors();
        $this->post("{$base}/section_employment");
        $this->post("{$base}/documents");
        $this->post("/portal/orders/{$order->uuid}/submit", ['attest' => 1])->assertSessionHasNoErrors();
        $this->assertSame('requested', $order->fresh()->status);

        return $order->fresh();
    }

    public function test_reorder_finds_orders_of_the_company_by_name_or_order_id(): void
    {
        $order = $this->earlierOrder();
        $other = ClientUser::factory()->create();
        $other->assignRole('Client Administrator');

        $this->get('/portal/orders/new')->assertSee('href="'.route('portal.orders.reorder').'"', false)->assertSee('Reorder');
        $this->get('/portal/orders/reorder?q=jamie+rivera')->assertOk()->assertSee($order->reference)->assertSee(route('portal.orders.reorder.show', $order), false);
        $this->get('/portal/orders/reorder?q='.$order->reference)->assertSee('Jamie Rivera');
        $this->get('/portal/orders/reorder?q=nobody')->assertSee('No Matching Orders')->assertDontSee($order->reference);

        // Another client never finds or opens it.
        $this->actingAs($other, 'client')->get('/portal/orders/reorder?q=jamie')->assertDontSee($order->reference);
        $this->get(route('portal.orders.reorder.show', $order))->assertNotFound();
        $this->post(route('portal.orders.reorder.store', $order), ['products' => $this->products(5), 'email' => 'x@example.com', 'fill_mode' => 'applicant'])->assertNotFound();
    }

    public function test_reorder_on_behalf_reuses_details_asks_only_for_missing_sections_and_a_new_signed_authorization(): void
    {
        $old = $this->earlierOrder();

        $this->get(route('portal.orders.reorder.show', $old))->assertOk()
            ->assertSee('Reorder for Jamie Rivera')->assertSee('Personal Details')->assertSee('Employment History (1)')
            ->assertSee('Covers: ')->assertSee('Employment Verification, ')->assertSee(Product::where('legacy_id', 5)->value('name').'.')
            ->assertSee('value="'.$this->products(3)[0].'" checked', false)
            ->assertDontSee('123-45-6789');

        // Keep OIG, drop Employment, add Education: education is not on file.
        $products = $this->products(5, 2);
        $this->post(route('portal.orders.reorder.store', $old), ['products' => $products, 'email' => 'jamie.new@example.com', 'fill_mode' => 'client'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $new = Order::latest('id')->firstOrFail();
        $this->assertNotSame($old->id, $new->id);
        $this->assertNotSame($old->applicant_id, $new->applicant_id, 'The new order has its own applicant record.');
        $this->assertSame(['jamie.new@example.com', '123-45-6789', '1990-04-12'], [$new->applicant->email, $new->applicant->national_id, $new->applicant->date_of_birth]);
        $this->assertEqualsCanonicalizing($products, $new->searches()->pluck('product_id')->all());
        $this->assertSame(1, $new->entries()->where('section_key', 'address')->count());
        $this->assertSame(0, $new->entries()->where('section_key', 'employment')->count(), 'Sections the new searches do not need are not copied.');
        $this->assertSame(0, $new->consents()->count());
        $this->assertSame(0, $new->documents()->count(), 'The old signed authorization is never reused.');
        $this->assertTrue($new->statusHistory()->where('reason', 'like', '%Reorder of '.$old->reference.'%')->exists());
        $this->assertTrue(AuditLog::where('event', 'order_reordered')->exists());

        // The form opens at the first page still needed: the new signed authorization.
        $base = "/portal/orders/{$new->uuid}/form";
        $this->get($base)->assertRedirect("{$base}/fcra_disclosure");
        $this->post("{$base}/fcra_disclosure", ['acknowledge' => 1])->assertRedirect("{$base}/signed_release");
        $this->post("{$base}/signed_release/documents", ['category' => 'signed_release', 'file' => UploadedFile::fake()->create('new-release.pdf', 100, 'application/pdf')]);
        $this->post("{$base}/signed_release", ['confirm' => 1])->assertRedirect("{$base}/state_notices");
        $this->post("{$base}/state_notices", ['acknowledge' => 1])->assertRedirect("{$base}/section_education");
        $this->post("{$base}/section_education")->assertSessionHasErrors('entries');
        $this->post("{$base}/section_education/entries", ['institution' => 'Georgia State University', 'degree' => "Bachelor's Degree", 'graduated' => 'yes', 'graduation' => '2012-05', 'city' => 'Atlanta', 'country_code' => 'US'])->assertSessionHasNoErrors();
        // Pages reused from the earlier order are passed over.
        $this->post("{$base}/section_education")->assertRedirect("{$base}/review");
        $this->post("/portal/orders/{$new->uuid}/submit", ['attest' => 1])->assertRedirect("/portal/orders/{$new->uuid}");
        $this->assertSame('requested', $new->fresh()->status);
        $this->assertSame('requested', $old->fresh()->status, 'The earlier order is unchanged.');
    }

    public function test_reorder_by_link_emails_the_applicant_who_fills_only_what_is_missing(): void
    {
        $old = $this->earlierOrder();
        $this->post(route('portal.orders.reorder.store', $old), ['products' => $this->products(3, 5), 'email' => 'jamie@example.com', 'fill_mode' => 'applicant'])
            ->assertSessionHasNoErrors();
        $new = Order::latest('id')->firstOrFail();
        $this->assertSame(1, $new->entries()->where('section_key', 'employment')->count());

        $token = null;
        Notification::assertSentOnDemand(ApplicantFormInvitation::class, function ($n) use (&$token, $new) {
            $token = $n->token;

            return $n->order->is($new);
        });
        $this->app['auth']->forgetGuards();
        $this->get("/apply/{$token}");
        // Personal details and address are on file; the applicant starts at the disclosure and signs electronically.
        $this->get('/apply/form')->assertRedirect('/apply/form/fcra_disclosure');
        $this->get('/apply/form/personal_details')->assertOk()->assertSee('value="Jamie"', false)->assertDontSee('123-45-6789');
    }

    public function test_reorder_needs_at_least_one_search(): void
    {
        $old = $this->earlierOrder();
        $before = Order::count();
        $this->post(route('portal.orders.reorder.store', $old), ['products' => [], 'email' => 'jamie@example.com', 'fill_mode' => 'client'])->assertSessionHasErrors('products');
        $this->assertSame($before, Order::count());
    }

    public function test_orders_list_opens_the_order_from_the_applicant_name_too(): void
    {
        $order = $this->earlierOrder();
        $url = route('portal.orders.show', $order);
        $this->get('/portal/orders')->assertOk()
            ->assertSee('<a href="'.$url.'">'.$order->reference.'</a>', false)
            ->assertSee('<a href="'.$url.'">Jamie Rivera</a>', false);
    }
}
