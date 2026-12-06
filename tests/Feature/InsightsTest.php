<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Bundle;
use App\Models\ClientUser;
use App\Models\Order;
use App\Models\Product;
use App\Models\ResultTemplate;
use App\Models\SavedView;
use App\Models\StaffUser;
use App\Services\Billing;
use App\Services\CaseProcessing;
use App\Services\OrderPlacement;
use App\Support\Csv;
use Database\Seeders\ConsentDocumentSeeder;
use Database\Seeders\DefaultFormTemplateSeeder;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class InsightsTest extends TestCase
{
    private ClientUser $client;

    private StaffUser $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ConsentDocumentSeeder::class, ProductCatalogSeeder::class, DefaultFormTemplateSeeder::class]);
        Notification::fake();
        Product::where('legacy_id', 5)->update(['standard_price' => 10]);
        Product::where('legacy_id', 18)->update(['standard_price' => 25]);
        $this->client = ClientUser::factory()->create();
        $this->client->assignRole('Client Administrator');
        $this->staff = $this->signInStaff();
    }

    private function product(int $legacy): Product
    {
        return Product::where('legacy_id', $legacy)->firstOrFail();
    }

    private function placeCase(array $legacy = [5, 18], string $first = 'Jamie', ?Bundle $bundle = null): Order
    {
        $order = app(OrderPlacement::class)->place($this->client->company, $this->client, ['first_name' => $first, 'last_name' => 'Rivera', 'email' => strtolower($first).'@example.com'],
            collect($legacy)->map(fn ($l) => $this->product($l)->id)->all(), $bundle, 'applicant');
        $order->forceFill(['requested_at' => now(), 'submitted_at' => now()])->save();
        $order->transitionTo('requested');
        app(CaseProcessing::class)->moveToOngoing($order->fresh(), $this->staff);

        return $order->fresh();
    }

    private function complete(Order $order, ?StaffUser $by = null, string $found = 'no'): Order
    {
        foreach ($order->searches()->get() as $search) {
            app(CaseProcessing::class)->saveResult($search, null, ['record_found' => $found], true, $by ?? $this->staff);
        }

        return $order->fresh();
    }

    public function test_audit_entries_carry_the_case_they_belong_to(): void
    {
        $order = $this->complete($this->placeCase());
        $county = $order->searches()->where('product_id', $this->product(18)->id)->first();

        $log = AuditLog::where('auditable_type', 'search_result')->where('order_search_id', $county->id)->firstOrFail();
        $this->assertSame($order->id, $log->order_id);
        $this->assertSame($this->product(18)->id, $log->product_id);
        $this->assertSame($order->applicant_id, $log->applicant_id);
        $this->assertSame($order->company_id, $log->company_id);
        $this->assertSame($order->id, AuditLog::where('event', 'status_changed')->latest('id')->first()->order_id);
    }

    public function test_activity_explorer_filters_and_exports(): void
    {
        $jamie = $this->complete($this->placeCase([5, 18], 'Jamie'));
        $this->placeCase([5], 'Priya');

        $this->get('/ops/activity')->assertOk()->assertSee('Activity Explorer')->assertSee('Status changed');

        // By case, applicant, search type, person and kind of action.
        $this->get('/ops/activity?case='.$jamie->reference)->assertOk()->assertSee($jamie->reference)->assertDontSee('priya@example.com');
        $this->get('/ops/activity?applicant=priya')->assertOk()->assertSee('Priya');
        $byType = $this->get('/ops/activity?product='.$this->product(18)->id)->assertOk()->viewData('logs');
        $this->assertSame([$this->product(18)->id], collect($byType->items())->pluck('product_id')->unique()->values()->all());
        $status = $this->get('/ops/activity?action=group:status&actor=staff:'.$this->staff->id)->assertOk()->viewData('logs');
        $this->assertNotEmpty($status->items());
        $this->assertSame(['status_changed'], collect($status->items())->pluck('event')->unique()->values()->all());
        $this->assertSame([$this->staff->id], collect($status->items())->pluck('actor_id')->unique()->values()->all());
        $this->get('/ops/activity?action=group:deletions')->assertOk()->assertSee('No activity found');
        $this->get('/ops/activity?from='.now()->addDay()->format('m/d/Y'))->assertOk()->assertSee('No activity found');

        $csv = $this->get('/ops/activity/export?case='.$jamie->reference)->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8')->streamedContent();
        $this->assertStringContainsString('Old values', $csv);
        $this->assertStringContainsString($jamie->reference, $csv);
        $this->assertStringNotContainsString('Priya', $csv);
        $this->assertDatabaseHas('audit_logs', ['event' => 'activity_exported']);
    }

    public function test_activity_explorer_never_shows_secrets_and_is_staff_only(): void
    {
        $order = $this->placeCase();
        $order->applicant->update(['national_id' => '123-45-6789']);
        $this->get('/ops/activity?case='.$order->reference)->assertOk()->assertDontSee('123-45-6789')->assertSee('[redacted]');

        $this->signInStaff('Billing');
        $this->get('/ops/activity')->assertForbidden();
        $this->signInStaff('Operations');
        $this->get('/ops/activity')->assertOk();
        $this->get('/ops/insights')->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->client, 'client');
        $this->get('/ops/activity')->assertRedirect();
    }

    public function test_csv_cells_cannot_run_formulas(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", Csv::cell('=HYPERLINK("x")'));
        $this->assertSame("'@SUM(A1)", Csv::cell('@SUM(A1)'));
        $this->assertSame('-12.50', Csv::cell('-12.50'));
        $this->assertSame('Jamie', Csv::cell('Jamie'));
    }

    public function test_management_dashboard_figures_and_exports(): void
    {
        $order = $this->placeCase([5, 18]);
        $order->searches()->where('product_id', $this->product(18)->id)->update(['third_party_fee' => '7.50']);
        $this->complete($order, found: 'yes');
        $this->placeCase([5], 'Priya'); // placed, not completed
        $billing = app(Billing::class);
        $billing->issue($billing->createDraft($this->client->company, today()->toImmutable(), today()->toImmutable(), $this->staff), $this->staff);

        $page = $this->get('/ops/insights?period=this_month')->assertOk();
        $page->assertSee('$42.50')->assertSee('100.0%')->assertSee($this->client->company->name)->assertSee('County criminal');
        $report = $page->viewData('report');
        $this->assertSame(2, $report['kpis']['placed']);
        $this->assertSame(1, $report['kpis']['completed_orders']);
        $this->assertSame(4250, $report['kpis']['value']);
        $this->assertSame(4250, $report['kpis']['invoiced']);
        $this->assertSame(0.0, $report['kpis']['avg_days']);

        $this->get('/ops/insights?client='.$this->client->company_id.'&from='.today()->format('m/d/Y').'&until='.today()->format('m/d/Y'))->assertOk()->assertSee('Showing '.$this->client->company->name);
        $csv = $this->get('/ops/insights/export/products?period=this_month')->assertOk()->streamedContent();
        $this->assertStringContainsString('County criminal', $csv);
        $this->assertStringContainsString('32.50', $csv);
        $this->get('/ops/insights/export/clients?period=last_year')->assertOk();
        $this->get('/ops/insights/export/months')->assertOk();
        $this->assertDatabaseHas('audit_logs', ['event' => 'insights_exported']);
    }

    public function test_staff_quality_counts_completions_reopens_and_corrections(): void
    {
        $alex = StaffUser::factory()->create(['name' => 'Alex Analyst']);
        $alex->assignRole('Operations');
        $order = $this->complete($this->placeCase([5, 18]), $alex);
        $county = $order->searches()->where('product_id', $this->product(18)->id)->first();

        $this->travel(1)->minutes();
        // The Owner reopens one of Alex's searches and corrects the findings.
        app(CaseProcessing::class)->reopenSearch($county, $this->staff, 'Wrong county searched');
        $this->travel(1)->minutes();
        app(CaseProcessing::class)->saveResult($county->fresh(), null, ['record_found' => 'yes'], true, $this->staff, 'Corrected county');

        $rows = $this->get('/ops/insights/staff?period=this_month')->assertOk()->assertSee('Alex Analyst')->viewData('rows');
        $alexRow = $rows->firstWhere('staff.id', $alex->id);
        $this->assertSame(2, $alexRow['completed']);
        $this->assertSame(1, $alexRow['reopened']);
        $this->assertSame(1, $alexRow['corrected']);
        $this->assertSame(50.0, $alexRow['reopen_rate']);
        $this->assertSame(['OIG exclusion list (LEIE)' => 1, 'County criminal, 7 years' => 1], $alexRow['by_type']->sortKeys()->reverse()->all() + []);
        $owner = $rows->firstWhere('staff.id', $this->staff->id);
        $this->assertSame(1, $owner['completed']);
        $this->assertSame(1, $owner['corrections_made']);

        $this->get("/ops/insights/staff/{$alex->id}?period=this_month")->assertOk()->assertSee('Wrong county searched')->assertSee($order->reference);
        $csv = $this->get('/ops/insights/staff/export?period=this_month')->assertOk()->streamedContent();
        $this->assertStringContainsString('Alex Analyst', $csv);
    }

    public function test_saved_views_are_personal_and_can_open_by_default(): void
    {
        $this->post('/ops/views', ['page' => 'cases', 'name' => 'Overdue at Sample', 'query' => 'queue=overdue&client=3&page=2', 'is_default' => 1])
            ->assertRedirect('/ops/cases?client=3&queue=overdue');
        $view = SavedView::firstOrFail();
        $this->assertTrue($view->is_default);

        $this->get('/ops/cases')->assertRedirect('/ops/cases?client=3&queue=overdue');
        $this->get('/ops/cases?view=all')->assertOk()->assertSee('Overdue at Sample');
        $this->put("/ops/views/{$view->id}/default")->assertRedirect();
        $this->assertFalse($view->fresh()->is_default);
        $this->get('/ops/cases')->assertOk();

        // Pages from the other area are refused; other people's views cannot be touched.
        $this->post('/ops/views', ['page' => 'portal-orders', 'name' => 'x'])->assertSessionHasErrors('page');
        $this->signInStaff();
        $this->delete("/ops/views/{$view->id}")->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->client, 'client');
        $this->post('/portal/views', ['page' => 'portal-orders', 'name' => 'Completed', 'query' => 'status=completed'])->assertRedirect('/portal/orders?status=completed');
        $this->get('/portal/orders?status=completed')->assertOk()->assertSee('Completed');
        $this->delete("/portal/views/{$view->id}")->assertNotFound();
    }

    public function test_result_wording_is_offered_while_entering_findings(): void
    {
        $this->post('/ops/result-templates', ['title' => 'No record', 'body' => 'No records were found.', 'is_active' => 1])->assertSessionHas('status');
        $this->post('/ops/result-templates', ['title' => 'County clear', 'body' => 'County search clear.', 'product_id' => $this->product(18)->id, 'is_active' => 1]);
        $this->post('/ops/result-templates', ['title' => 'OIG only', 'body' => 'OIG wording.', 'product_id' => $this->product(5)->id, 'is_active' => 1]);
        $this->get('/ops/result-templates')->assertOk()->assertSee('County clear');

        $order = $this->placeCase([18]);
        $search = $order->searches()->first();
        $page = $this->get("/ops/cases/{$order->uuid}/searches/{$search->id}")->assertOk();
        $this->assertSame(['County clear', 'No record', 'No record found', 'Record found', 'Unable to verify'], $page->viewData('wording')->pluck('title')->all());

        $t = ResultTemplate::where('title', 'OIG only')->first();
        $this->put("/ops/result-templates/{$t->id}", ['title' => 'OIG only', 'body' => 'Changed.', 'is_active' => 0])->assertSessionHas('status');
        $this->assertFalse($t->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'result_template', 'event' => 'updated']);
        $this->delete("/ops/result-templates/{$t->id}")->assertSessionHas('status');

        $this->signInStaff('Operations');
        $this->get('/ops/result-templates')->assertForbidden();
    }

    public function test_client_dashboard_shows_orders_and_searches_with_period_filters_and_no_turnaround(): void
    {
        $this->placeCase([5, 18]);
        $this->placeCase([5], 'Priya');

        $this->app['auth']->forgetGuards();
        $page = $this->actingAs($this->client, 'client')->get('/portal')->assertOk();
        $page->assertSee('Orders placed')->assertSee('Searches ordered')->assertDontSee('Invoiced this year')
            ->assertDontSee('business day')->assertDontSee('turnaround');
        $this->assertSame(['name' => 'OIG exclusion list (LEIE)', 'count' => 2], $page->viewData('searchesByType')['rows']->first());
        $this->assertSame(2, $page->viewData('ordersOverTime')->sum('placed'));
        $this->assertCount(12, $page->viewData('ordersOverTime'));

        foreach (['week' => 8, 'ytd' => now()->month, 'year' => 5] as $period => $bars) {
            $this->assertCount($bars, $this->get('/portal?orders='.$period)->assertOk()->viewData('ordersOverTime'));
        }
        $this->assertSame(3, $this->get('/portal?searches=week')->viewData('searchesByType')['total']);
        $this->get('/portal?searches=nonsense')->assertOk()->assertSee('This month');
    }
}
