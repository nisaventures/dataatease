<?php

namespace Tests\Feature;

use App\Models\ClientUser;
use App\Models\Company;
use App\Models\Product;
use Database\Seeders\ConsentDocumentSeeder;
use Database\Seeders\DefaultFormTemplateSeeder;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Round 27: the Client Portal search finds the company's own orders and the actions the user may use. */
class PortalSearchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ConsentDocumentSeeder::class, ProductCatalogSeeder::class, DefaultFormTemplateSeeder::class]);
        Notification::fake();
        config(['mail.default' => 'array']);
    }

    private function clientWithOrder(string $first, string $last, string $role = 'Client Administrator'): ClientUser
    {
        $user = ClientUser::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user, 'client')->post('/portal/orders', [
            'first_name' => $first, 'last_name' => $last, 'email' => strtolower($first).'@example.com',
            'products' => Product::where('legacy_id', 5)->pluck('id')->all(), 'fill_mode' => 'applicant',
        ])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();

        return $user;
    }

    public function test_finds_own_orders_by_name_and_never_another_companys(): void
    {
        $mine = $this->clientWithOrder('Jamie', 'Rivera');
        $other = $this->clientWithOrder('Jamie', 'Outsider');
        $this->assertNotSame($mine->company_id, $other->company_id);
        $ref = $mine->company->orders()->first()->reference;

        $this->actingAs($mine, 'client')->get('/portal/search?q=jamie+riv')->assertOk()->assertSee('Jamie Rivera')->assertDontSee('Outsider');
        $this->get('/portal/search?q='.$ref)->assertOk()->assertSee('Jamie Rivera');
        $this->get('/portal/search?q=jamie&dropdown=1')->assertOk()->assertSee('Jamie Rivera')->assertDontSee('Outsider')
            ->assertSee('See all results')->assertDontSee('<html', false);
    }

    public function test_finds_actions_the_user_may_use(): void
    {
        $user = $this->clientWithOrder('Ann', 'Lee');
        $this->actingAs($user, 'client')->get('/portal/search?q=reorder')->assertOk()->assertSee('Reorder')->assertSee(route('portal.orders.reorder'), false);
        $this->get('/portal/search?q=batch')->assertSee('Batch Order');
        $this->get('/portal/search?q=invoice')->assertSee(route('portal.invoices.index'), false);

        $manager = ClientUser::factory()->create(['company_id' => $user->company_id]);
        $manager->assignRole('Client Manager');
        $this->app['auth']->forgetGuards();
        $this->actingAs($manager, 'client')->get('/portal/search?q=invoice')->assertOk()->assertDontSee(route('portal.invoices.index'), false);
        $this->get('/portal/search?q=company')->assertDontSee(route('portal.company.edit'), false);
    }

    public function test_dashboard_has_the_search_box_and_customize_view_is_in_the_account_menu(): void
    {
        $user = $this->clientWithOrder('Ann', 'Lee');
        $this->actingAs($user, 'client')->get('/portal')->assertOk()
            ->assertSee('data-quick-search', false)
            ->assertSee('data-modal-open="customize-dashboard"', false)
            ->assertDontSee('class="btn" data-modal-open="customize-dashboard"', false);
        $this->get('/portal/orders')->assertSee(route('portal.dashboard', ['customize' => 1]), false);
        $this->get('/portal?customize=1')->assertSee('id="customize-dashboard" aria-labelledby="customize-title"  data-open-on-load', false);
    }
}
