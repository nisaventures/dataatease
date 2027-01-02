<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Bundle;
use App\Models\ClientUser;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderSearch;
use App\Models\Product;
use App\Models\StaffUser;
use App\Notifications\PlatformNotification;
use App\Services\Billing;
use App\Services\CaseProcessing;
use App\Services\OrderPlacement;
use App\Support\DashboardLayout;
use App\Support\Money;
use Database\Seeders\ConsentDocumentSeeder;
use Database\Seeders\DefaultFormTemplateSeeder;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BillingTest extends TestCase
{
    private ClientUser $client;

    private StaffUser $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ConsentDocumentSeeder::class, ProductCatalogSeeder::class, DefaultFormTemplateSeeder::class]);
        Notification::fake();
        Product::where('legacy_id', 5)->update(['standard_price' => 10]);  // OIG
        Product::where('legacy_id', 8)->update(['standard_price' => 12]);  // OFAC
        Product::where('legacy_id', 18)->update(['standard_price' => 25]); // County criminal
        $this->client = ClientUser::factory()->create();
        $this->client->assignRole('Client Administrator');
        $this->staff = $this->signInStaff();
    }

    private function product(int $legacy): Product
    {
        return Product::where('legacy_id', $legacy)->firstOrFail();
    }

    /** A case whose searches are all completed. */
    private function completedCase(array $legacy = [5, 18], ?Bundle $bundle = null): Order
    {
        $order = app(OrderPlacement::class)->place($this->client->company, $this->client, ['first_name' => 'Jamie', 'last_name' => 'Rivera', 'email' => 'j@example.com'],
            collect($legacy)->map(fn ($l) => $this->product($l)->id)->all(), $bundle, 'applicant');
        $order->forceFill(['requested_at' => now(), 'submitted_at' => now()])->save();
        $order->transitionTo('requested');
        $processing = app(CaseProcessing::class);
        $processing->moveToOngoing($order->fresh(), $this->staff);
        foreach ($order->searches()->get() as $search) {
            $processing->saveResult($search, null, ['record_found' => 'no'], true, $this->staff);
        }

        return $order->fresh();
    }

    public function test_full_cycle_draft_review_issue_and_lock(): void
    {
        $order = $this->completedCase();
        $county = $order->searches()->where('product_id', $this->product(18)->id)->first();
        $county->update(['third_party_fee' => '7.50', 'third_party_note' => 'Court fee']);

        // Price changes after the order never change what is billed (BL-02).
        $this->product(5)->update(['standard_price' => 99]);

        $this->get('/ops/billing/unbilled?until='.today()->format('m/d/Y'))->assertOk()->assertSee($this->client->company->name)->assertSee('$42.50');
        $this->post('/ops/billing/drafts', ['companies' => [$this->client->company_id], 'from' => today()->startOfMonth()->toDateString(), 'until' => today()->toDateString()])->assertRedirect();

        $invoice = Invoice::firstOrFail();
        $this->assertSame('draft', $invoice->status);
        $this->assertSame('42.50', $invoice->total);
        $this->assertSame(['draft'], $order->searches()->pluck('billing_status')->unique()->values()->all());

        // Quantity override on a draft line needs a reason (BL-11).
        $line = $invoice->lines()->where('order_search_id', $county->id)->where('kind', 'search')->first();
        $this->put("/ops/billing/invoices/{$invoice->id}/lines/{$line->id}", ['quantity' => 3, 'unit_price' => '25.00'])->assertSessionHasErrors('reason');
        $this->put("/ops/billing/invoices/{$invoice->id}/lines/{$line->id}", ['quantity' => 3, 'unit_price' => '25.00', 'reason' => 'Three counties searched'])->assertSessionHas('status');
        $this->post("/ops/billing/invoices/{$invoice->id}/adjustments", ['description' => 'Loyalty discount', 'amount' => '-5', 'reason' => 'Agreed with client']);
        $this->assertSame('87.50', $invoice->fresh()->total); // 10 + 75 + 7.50 - 5

        $this->get("/ops/billing/invoices/{$invoice->id}")->assertOk();
        $this->get("/ops/billing/invoices/{$invoice->id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->post("/ops/billing/invoices/{$invoice->id}/issue", ['due_date' => today()->addDays(30)->format('m/d/Y')])->assertSessionHas('status');
        $invoice->refresh();
        $this->assertSame('INV-'.now()->year.'-0001', $invoice->number);
        $this->assertSame('issued', $invoice->status);
        $this->assertSame(['invoiced'], $order->searches()->pluck('billing_status')->unique()->values()->all());
        Notification::assertSentTo($this->client, PlatformNotification::class, fn ($n) => $n->event === 'invoice_issued' && str_contains($n->subject, $invoice->number));

        // Issued invoices are locked (BL-13).
        $this->put("/ops/billing/invoices/{$invoice->id}/lines/{$line->id}", ['quantity' => 1, 'unit_price' => '1', 'reason' => 'Try to change'])->assertSessionHas('warning');
        $this->assertSame('87.50', $invoice->fresh()->total);

        // Nothing left to bill; the next invoice gets the next number.
        $this->assertSame(0, app(Billing::class)->unbilledTotal($this->client->company));
        $this->completedCase([8]);
        $this->post('/ops/billing/drafts', ['companies' => [$this->client->company_id], 'from' => today()->toDateString(), 'until' => today()->toDateString()]);
        $second = Invoice::where('status', 'draft')->firstOrFail();
        $this->post("/ops/billing/invoices/{$second->id}/issue", ['due_date' => today()->addDays(30)->format('m/d/Y')]);
        $this->assertSame('INV-'.now()->year.'-0002', $second->fresh()->number);
    }

    public function test_removing_a_line_or_discarding_a_draft_returns_work_to_unbilled(): void
    {
        $order = $this->completedCase([5, 8]);
        $invoice = app(Billing::class)->createDraft($this->client->company, today()->toImmutable(), today()->toImmutable(), $this->staff);
        $line = $invoice->lines()->first();

        $this->delete("/ops/billing/invoices/{$invoice->id}/lines/{$line->id}")->assertSessionHas('status');
        $this->assertSame('unbilled', OrderSearch::find($line->order_search_id)->billing_status);

        $this->delete("/ops/billing/invoices/{$invoice->id}")->assertRedirect();
        $this->assertSoftDeleted($invoice);
        $this->assertSame(['unbilled'], $order->searches()->pluck('billing_status')->unique()->values()->all());
    }

    public function test_fixed_price_package_is_billed_as_one_line(): void
    {
        $bundle = $this->client->company->bundles()->create(['name' => 'Healthcare pack', 'bundle_price' => '30.00']);
        $bundle->products()->sync([$this->product(5)->id, $this->product(8)->id]);
        $order = $this->completedCase([5, 8], $bundle);

        $this->assertSame('30.00', $order->bundle_price);
        $invoice = app(Billing::class)->createDraft($this->client->company, today()->toImmutable(), today()->toImmutable(), $this->staff);
        $this->assertSame(['package'], $invoice->lines()->pluck('kind')->all());
        $this->assertSame('30.00', $invoice->fresh()->total);
    }

    public function test_reopened_invoiced_work_is_flagged_and_can_be_billed_again(): void
    {
        $order = $this->completedCase([5]);
        $billing = app(Billing::class);
        $first = $billing->createDraft($this->client->company, today()->toImmutable(), today()->toImmutable(), $this->staff);
        $billing->issue($first, $this->staff);
        $search = $order->searches()->first();

        app(CaseProcessing::class)->reopenSearch($search, $this->staff, 'Client asked for a re-check');
        $this->assertSame('reopened_after_invoice', $search->fresh()->billing_status);
        $this->get('/ops/billing/review')->assertOk()->assertSee($first->number);

        // Not completed yet: cannot bill again.
        $this->post("/ops/billing/review/{$search->id}", ['decision' => 'rebill', 'reason' => 'Extra work'])->assertSessionHas('warning');

        app(CaseProcessing::class)->saveResult($search->fresh(), null, ['record_found' => 'no'], true, $this->staff);
        $this->post("/ops/billing/review/{$search->id}", ['decision' => 'rebill', 'reason' => 'Extra work'])->assertRedirect();
        $rebill = Invoice::where('status', 'draft')->firstOrFail();
        $this->assertTrue($rebill->lines()->first()->is_rebill);
        $this->assertStringStartsWith('Re-check:', $rebill->lines()->first()->description);
    }

    public function test_quantity_and_price_overrides_on_a_search_need_a_reason_and_stop_once_invoiced(): void
    {
        $order = $this->completedCase([18]);
        $search = $order->searches()->first();
        $url = "/ops/cases/{$order->uuid}/searches/{$search->id}/billing";

        $this->put($url, ['quantity' => 2, 'unit_price' => '20.00'])->assertSessionHasErrors('reason');
        $this->put($url, ['quantity' => 2, 'unit_price' => '20.00', 'reason' => 'Two counties'])->assertSessionHas('status');
        $this->assertSame(4000, app(Billing::class)->unbilledTotal($this->client->company));

        app(Billing::class)->createDraft($this->client->company, today()->toImmutable(), today()->toImmutable(), $this->staff);
        $this->put($url, ['quantity' => 5, 'unit_price' => '20.00', 'reason' => 'More counties'])->assertSessionHas('warning');
    }

    public function test_one_save_button_stores_price_and_third_party_fee_together(): void
    {
        $order = $this->completedCase([18]);
        $search = $order->searches()->first();
        $url = "/ops/cases/{$order->uuid}/searches/{$search->id}/fee";
        $this->get("/ops/cases/{$order->uuid}/searches/{$search->id}")->assertOk()->assertSee('Save Billing')
            ->assertDontSee('Save Quantity and Price')->assertDontSee('>Save Fee<', false);

        // Only the fee changes: no reason needed.
        $this->put($url, ['quantity' => $search->quantity, 'unit_price' => $search->unit_price, 'no_charge' => 0, 'third_party_fee' => '7.50', 'third_party_note' => 'County court'])->assertSessionHas('status');
        $this->assertSame('7.50', (string) $search->fresh()->third_party_fee);

        // Price changes without a reason: nothing is saved.
        $this->put($url, ['quantity' => 2, 'unit_price' => '20.00', 'no_charge' => 0, 'third_party_fee' => '9.00', 'third_party_note' => 'County court'])->assertSessionHasErrors('reason');
        $this->assertSame(1, $search->fresh()->quantity);
        $this->assertSame('7.50', (string) $search->fresh()->third_party_fee);

        // Everything at once with a reason.
        $this->put($url, ['quantity' => 2, 'unit_price' => '20.00', 'no_charge' => 0, 'reason' => 'Two counties', 'third_party_fee' => '9.00', 'third_party_note' => 'Two county courts'])->assertSessionHas('status');
        $fresh = $search->fresh();
        $this->assertSame([2, '20.00', '9.00', 'Two county courts'], [$fresh->quantity, (string) $fresh->unit_price, (string) $fresh->third_party_fee, $fresh->third_party_note]);
    }

    public function test_ready_to_bill_uses_the_whole_period_and_reminds_about_older_unbilled_work(): void
    {
        $old = $this->completedCase([5]);
        $old->searches()->update(['completed_at' => '2026-12-27 10:00:00']);
        $new = $this->completedCase([18]);
        $new->searches()->update(['completed_at' => '2027-01-02 10:00:00']);
        $this->travelTo('2027-01-03 09:00:00');

        $page = $this->get('/ops/billing/unbilled?from=01/01/2027&until=01/02/2027')->assertOk()
            ->assertSee('still unbilled from before 01/01/2027')->assertSee('Include From 12/27/2026');
        $searches = $page->viewData('rows')->first()['searches'];
        $this->assertSame([$new->id], $searches->pluck('order_id')->unique()->values()->all(), 'Only work completed in the period.');
        $this->assertMatchesRegularExpression('/<th>Applicant<\/th><th>Search<\/th>/', $page->getContent());

        // A draft for the period leaves the older work unbilled.
        $this->post('/ops/billing/drafts', ['companies' => [$this->client->company_id], 'from' => '01/01/2027', 'until' => '01/02/2027'])->assertRedirect();
        $this->assertSame('draft', $new->searches()->first()->billing_status);
        $this->assertSame('unbilled', $old->searches()->first()->billing_status);

        $this->get('/ops/billing/unbilled?from=12/27/2026&until=01/02/2027')->assertOk()->assertDontSee('still unbilled from before');
    }

    public function test_payments_credit_notes_ageing_and_overdue_reminder(): void
    {
        $this->completedCase([5, 18]); // 35.00
        $billing = app(Billing::class);
        $invoice = $billing->issue($billing->createDraft($this->client->company, today()->toImmutable(), today()->toImmutable(), $this->staff), $this->staff);

        $this->post("/ops/billing/invoices/{$invoice->id}/payments", ['amount' => '50', 'paid_on' => today()->format('m/d/Y'), 'method' => 'ach'])->assertSessionHasErrors('amount');
        $this->post("/ops/billing/invoices/{$invoice->id}/payments", ['amount' => '20', 'paid_on' => today()->format('m/d/Y'), 'method' => 'check', 'reference' => '1042'])->assertSessionHas('status');
        $this->assertSame('partially_paid', $invoice->fresh()->status);
        $this->assertSame('15.00', $invoice->fresh()->balance());

        // Overdue: one reminder only.
        $this->travel(40)->days();
        $this->assertTrue($invoice->fresh()->isOverdue());
        $this->assertSame(1500, $billing->ageing()->first()['buckets']['1_30']);
        $this->artisan('dae:invoice-reminders');
        $this->artisan('dae:invoice-reminders');
        $this->assertCount(1, Notification::sent($this->client, PlatformNotification::class, fn ($n) => $n->event === 'invoice_overdue'));
        $this->assertCount(1, Notification::sent($this->client, PlatformNotification::class, fn ($n) => $n->event === 'invoice_issued'));

        // A credit memo for the rest settles it.
        $this->post("/ops/billing/invoices/{$invoice->id}/credit", ['amount' => '15', 'reason' => 'Goodwill credit'])->assertRedirect();
        $credit = Invoice::where('type', 'credit_note')->firstOrFail();
        $this->post("/ops/billing/invoices/{$credit->id}/issue", ['due_date' => today()->addDays(30)->format('m/d/Y')]);
        $this->assertSame('CN-'.now()->year.'-0001', $credit->fresh()->number);
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('0.00', $invoice->fresh()->balance());
        $this->get('/ops/billing')->assertOk();
    }

    public function test_clients_see_only_their_issued_invoices(): void
    {
        $this->completedCase([5]);
        $billing = app(Billing::class);
        $issued = $billing->issue($billing->createDraft($this->client->company, today()->toImmutable(), today()->toImmutable(), $this->staff), $this->staff);
        $this->completedCase([8]);
        $draft = $billing->createDraft($this->client->company, today()->toImmutable(), today()->toImmutable(), $this->staff);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->client, 'client');
        $this->get('/portal/invoices')->assertOk()->assertSee($issued->number)->assertDontSee('Draft');
        $this->get("/portal/invoices/{$issued->id}")->assertOk()->assertSee('OIG Exclusion List');
        $this->get("/portal/invoices/{$draft->id}")->assertNotFound();
        $this->get("/portal/invoices/{$issued->id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get('/portal/invoices/statement')->assertOk();

        $other = ClientUser::factory()->create();
        $other->assignRole('Client Administrator');
        $this->actingAs($other, 'client')->get("/portal/invoices/{$issued->id}")->assertNotFound();

        $manager = ClientUser::factory()->for($this->client->company)->create();
        $manager->assignRole('Client Manager');
        $this->actingAs($manager, 'client')->get('/portal/invoices')->assertForbidden();
    }

    public function test_billing_permissions(): void
    {
        $this->signInStaff('Operations');
        $this->get('/ops/billing')->assertForbidden();

        $this->signInStaff('Billing');
        $this->get('/ops/billing')->assertOk();
        $this->get('/ops/billing/settings')->assertOk();
        $this->put('/ops/billing/settings', ['business_name' => 'Data At Ease LLC', 'invoice_prefix' => 'DAE', 'credit_prefix' => 'DCN', 'payment_terms_days' => 15, 'tax_rate' => 0, 'reason' => 'Set up billing'])->assertRedirect();
        $this->assertSame('DAE', Billing::profile()['invoice_prefix']);

        $this->signInStaff('Read-only');
        $this->get('/ops/billing/invoices')->assertOk();
        $this->post('/ops/billing/drafts', ['companies' => [1], 'from' => '2026-01-01', 'until' => '2026-01-31'])->assertForbidden();
    }

    public function test_an_invoice_made_outside_the_system_can_be_uploaded_and_is_tracked(): void
    {
        Storage::fake('local');
        $company = $this->client->company;
        $pdf = fn () => UploadedFile::fake()->createWithContent('INV-7781.pdf', "%PDF-1.4\n% uploaded invoice\n");
        $this->get('/ops/billing/invoices')->assertOk()->assertSee('Upload Invoice');

        // Checks: PDF only, balance not above the total, due date not before the invoice date.
        $bad = ['company_id' => $company->id, 'number' => 'INV-7781', 'issue_date' => '12/01/2026', 'due_date' => '11/01/2026', 'total' => '500', 'balance' => '600',
            'pdf' => UploadedFile::fake()->create('invoice.docx', 10)];
        $this->post('/ops/billing/invoices/upload', $bad)->assertSessionHasErrors(['due_date', 'balance', 'pdf']);

        // Partly paid already: balance 350 of 500, due date in the past, so it is overdue.
        $this->post('/ops/billing/invoices/upload', ['company_id' => $company->id, 'number' => 'INV-7781', 'issue_date' => '11/01/2026', 'due_date' => '12/01/2026',
            'total' => '500.00', 'balance' => '350.00', 'pdf' => $pdf()])->assertRedirect()->assertSessionHas('status', 'Invoice INV-7781 uploaded. The client can see it and has been notified.');
        $invoice = Invoice::where('number', 'INV-7781')->firstOrFail();
        $this->assertSame(['partially_paid', '500.00', '350.00', '2026-12-01'], [$invoice->status, $invoice->total, $invoice->balance(), $invoice->due_date->toDateString()]);
        $this->assertTrue($invoice->isOverdue());
        $this->assertTrue($invoice->isUploaded());
        $this->post('/ops/billing/invoices/upload', ['company_id' => $company->id, 'number' => 'INV-7781', 'issue_date' => '11/01/2026', 'due_date' => '12/01/2026', 'total' => '1', 'balance' => '1', 'pdf' => $pdf()])
            ->assertSessionHasErrors(['number' => 'An invoice with this number already exists.']);

        // Staff and the client download the uploaded PDF itself.
        $this->get("/ops/billing/invoices/{$invoice->id}")->assertOk()->assertSee('Uploaded invoice: the PDF is the original.');
        $this->assertStringContainsString('uploaded invoice', $this->get("/ops/billing/invoices/{$invoice->id}/pdf")->assertOk()->streamedContent());
        $this->actingAs($this->client, 'client');
        $this->get('/portal/invoices')->assertOk()->assertSee('INV-7781');
        $this->get("/portal/invoices/{$invoice->id}")->assertOk()->assertSee('The full invoice is in the PDF')->assertSee('$350.00');
        $this->assertStringContainsString('uploaded invoice', $this->get("/portal/invoices/{$invoice->id}/pdf")->assertOk()->streamedContent());
        DashboardLayout::save('portal', $this->client, [['key' => 'invoices', 'hidden' => false]]);
        $this->get('/portal')->assertSee('INV-7781')->assertSee('$350.00');

        // A payment settles it like any other invoice.
        app(Billing::class)->recordPayment($invoice, ['amount' => '350.00', 'paid_on' => now()->toDateString(), 'method' => 'ach'], $this->staff);
        $this->assertSame(['paid', '0.00'], [$invoice->fresh()->status, $invoice->fresh()->balance()]);
    }

    public function test_a_sent_uploaded_invoice_can_be_corrected_with_a_reason(): void
    {
        Storage::fake('local');
        $company = $this->client->company;
        $this->post('/ops/billing/invoices/upload', ['company_id' => $company->id, 'number' => 'INV-90', 'issue_date' => '11/01/2026', 'due_date' => '12/01/2026',
            'total' => '200.00', 'balance' => '200.00', 'pdf' => UploadedFile::fake()->createWithContent('wrong.pdf', "%PDF-1.4\n% wrong file\n")])->assertRedirect();
        $invoice = Invoice::where('number', 'INV-90')->firstOrFail();
        $this->get("/ops/billing/invoices/{$invoice->id}")->assertOk()->assertSee('Edit Invoice');

        $edit = fn (array $over = []) => $this->put("/ops/billing/invoices/{$invoice->id}/uploaded", $over + ['_form' => 'edit-invoice', 'number' => 'INV-91', 'issue_date' => '11/02/2026',
            'due_date' => '12/15/2026', 'total' => '2000.00', 'balance' => '1500.00', 'reason' => 'Typed the wrong amount and attached the wrong file']);
        $edit(['reason' => ''])->assertSessionHasErrors('reason');
        $edit(['balance' => '2500'])->assertSessionHasErrors('balance');

        $edit(['pdf' => UploadedFile::fake()->createWithContent('right.pdf', "%PDF-1.4\n% right file\n")])->assertRedirect()->assertSessionHas('status');
        $invoice->refresh();
        $this->assertSame(['INV-91', '2000.00', '1500.00', '2026-12-15', 'partially_paid'], [$invoice->number, $invoice->total, $invoice->balance(), $invoice->due_date->toDateString(), $invoice->status]);
        $this->assertSame('2000.00', $invoice->lines()->first()->amount);
        $this->assertStringContainsString('right file', $this->get("/ops/billing/invoices/{$invoice->id}/pdf")->streamedContent());
        $this->assertDatabaseHas('audit_logs', ['event' => 'invoice_corrected', 'auditable_id' => $invoice->id]);

        // A payment recorded later is kept; the balance cannot exceed what is left after it.
        app(Billing::class)->recordPayment($invoice, ['amount' => '300.00', 'paid_on' => now()->toDateString(), 'method' => 'ach'], $this->staff);
        $edit(['balance' => '1800'])->assertSessionHasErrors('balance');
        $edit(['balance' => '1700'])->assertRedirect();
        $this->assertSame(['1700.00', 1], [$invoice->fresh()->balance(), $invoice->payments()->where('method', 'ach')->count()]);

        // The client sees the corrected invoice and file.
        $this->actingAs($this->client, 'client');
        $this->get('/portal/invoices')->assertOk()->assertSee('INV-91')->assertDontSee('INV-90');
        $this->assertStringContainsString('right file', $this->get("/portal/invoices/{$invoice->id}/pdf")->streamedContent());

        // Read-only staff cannot edit; generated invoices have no Edit option.
        $this->app['auth']->forgetGuards();
        $this->signInStaff('Read-only');
        $this->get("/ops/billing/invoices/{$invoice->id}")->assertDontSee('Edit Invoice');
        $edit()->assertForbidden();
    }

    public function test_invoice_lines_are_grouped_by_order_with_base_price_and_third_party_fee(): void
    {
        $first = $this->completedCase();
        $first->searches()->where('product_id', $this->product(18)->id)->first()->update(['third_party_fee' => '7.50', 'third_party_note' => 'Court fee']);
        $second = $this->completedCase([5]);
        $billing = app(Billing::class);
        $invoice = $billing->issue($billing->createDraft($this->client->company, today()->toImmutable(), today()->toImmutable(), $this->staff), $this->staff);

        $groups = $invoice->groupedLines();
        $this->assertSame([$first->reference.' · '.$first->applicant->fullName(), $second->reference.' · '.$second->applicant->fullName()], array_column($groups, 'title'));
        $county = collect($groups[0]['rows'])->firstWhere('name', $this->product(18)->name);
        $this->assertSame(['1', '25.00', '7.50', '32.50'], [$county['qty'], $county['base'], $county['third'], $county['total']]);
        $this->assertCount(2, $groups[0]['rows'], 'The fee sits on its search row, not on a row of its own.');
        $this->assertSame('42.50', Money::decimal(collect($groups)->flatMap(fn ($g) => $g['rows'])->where('name', '!=', 'x')->filter(fn ($r) => in_array($r['name'], [$this->product(18)->name, $this->product(5)->name], true))->take(2)->sum(fn ($r) => Money::cents($r['total']))));

        $this->actingAs($this->client, 'client')->get("/portal/invoices/{$invoice->id}")->assertOk()
            ->assertSee('Base Price')->assertSee('Third-Party Fee')->assertSee($first->reference.' · '.$first->applicant->fullName())->assertSee('$32.50');
    }

    public function test_search_page_has_one_billing_card_with_the_third_party_fee(): void
    {
        $order = $this->completedCase();
        $search = $order->searches()->first();
        $html = $this->get("/ops/cases/{$order->uuid}/searches/{$search->id}")->assertOk()->assertSee('Base Price')->getContent();
        $this->assertSame(1, substr_count($html, '<h3>Billing</h3>'));
        $this->assertStringNotContainsString('<h3>Third-Party Fee</h3>', $html);
        $this->assertStringContainsString('<h4 class="billing-sub">Third-Party Fee</h4>', $html);
    }

    public function test_issued_invoice_can_be_edited_and_issued_again_with_a_chosen_due_date_and_no_email(): void
    {
        $order = $this->completedCase();
        $this->post('/ops/billing/drafts', ['companies' => [$this->client->company_id], 'from' => today()->toDateString(), 'until' => today()->toDateString()]);
        $invoice = Invoice::firstOrFail();

        // The due date is chosen, not assumed; the modal never says the client is emailed.
        $this->get("/ops/billing/invoices/{$invoice->id}")->assertOk()->assertSee('data-modal-open="issue-invoice"', false)->assertDontSee('is emailed');
        $this->post("/ops/billing/invoices/{$invoice->id}/issue")->assertSessionHasErrors('due_date');
        $this->post("/ops/billing/invoices/{$invoice->id}/issue", ['due_date' => today()->subDay()->format('m/d/Y')])->assertSessionHas('warning');
        $due = today()->addDays(12);
        $this->post("/ops/billing/invoices/{$invoice->id}/issue", ['due_date' => $due->format('m/d/Y')])->assertSessionHas('status');
        $invoice->refresh();
        $number = $invoice->number;
        $this->assertSame('issued', $invoice->status);
        $this->assertSame($due->toDateString(), $invoice->due_date->toDateString());
        Notification::assertSentTo($this->client, PlatformNotification::class, fn ($n, $channels) => $n->event === 'invoice_issued' && $channels === ['database']);

        // Reopen for editing (reason required): it leaves the portal until issued again.
        $this->get("/ops/billing/invoices/{$invoice->id}")->assertSee('data-modal-open="reopen-invoice"', false);
        $this->post("/ops/billing/invoices/{$invoice->id}/reopen")->assertSessionHasErrors('reason');
        $this->post("/ops/billing/invoices/{$invoice->id}/reopen", ['reason' => 'A search was missed'])->assertSessionHas('status');
        $this->assertSame('draft', $invoice->fresh()->status);
        $this->assertSame($number, $invoice->fresh()->number);
        $this->get("/ops/billing/invoices/{$invoice->id}")->assertSee('Issue Again')->assertDontSee('Discard Draft');
        $this->assertTrue(AuditLog::where('event', 'invoice_reopened')->exists());

        // Correct a price and add an adjustment, then issue again with the same number and date.
        $line = $invoice->lines()->where('kind', 'search')->first();
        $this->put("/ops/billing/invoices/{$invoice->id}/lines/{$line->id}", ['quantity' => 2, 'unit_price' => '10.00', 'reason' => 'Two counties searched'])->assertSessionHas('status');
        $this->post("/ops/billing/invoices/{$invoice->id}/adjustments", ['description' => 'Missed courier fee', 'amount' => '4', 'reason' => 'Missed on first issue']);
        $total = $invoice->fresh()->total;
        $this->post("/ops/billing/invoices/{$invoice->id}/issue", ['due_date' => today()->addDays(20)->format('m/d/Y')])->assertSessionHas('status');
        $invoice->refresh();
        $this->assertSame('issued', $invoice->status);
        $this->assertSame($number, $invoice->number);
        $this->assertSame($total, $invoice->total);
        $this->assertSame(today()->addDays(20)->toDateString(), $invoice->due_date->toDateString());
        $this->assertSame(['invoiced'], $order->searches()->pluck('billing_status')->unique()->values()->all());
        $this->assertSame(1, Invoice::count());
    }

    public function test_fee_changed_after_invoice_is_flagged_and_only_the_difference_is_billed(): void
    {
        $order = $this->completedCase([18]);
        $billing = app(Billing::class);
        $search = $order->searches()->first();
        $search->update(['third_party_fee' => '7.50']);
        $first = $billing->issue($billing->createDraft($this->client->company, today()->toImmutable(), today()->toImmutable(), $this->staff), $this->staff, today()->addDays(30));
        $this->post("/ops/billing/invoices/{$first->id}/payments", ['amount' => $first->total, 'paid_on' => today()->format('m/d/Y'), 'method' => 'ach'])->assertSessionHas('status');
        $this->assertSame('paid', $first->fresh()->status);

        // Saving a higher fee on the invoiced (and paid) search flags the difference.
        $url = "/ops/cases/{$order->uuid}/searches/{$search->id}/fee";
        $this->put($url, ['third_party_fee' => '9.50', 'third_party_note' => 'Court fee'])->assertSessionHas('status');
        $this->assertSame('changed_after_invoice', $search->fresh()->billing_status);
        $this->assertSame(200, $billing->feeDifference($search->fresh()));
        $this->get("/ops/cases/{$order->uuid}/searches/{$search->id}")->assertSee('of the third-party fee is not billed yet');
        $this->get('/ops/billing/unbilled')->assertSee('Review Changes After Invoice');
        $this->get('/ops/billing/review')->assertOk()->assertSee($first->number)->assertSee('+$2.00')->assertSee('Bill the Difference')->assertDontSee('value="rebill"', false);

        // Bill the difference only: one $2.00 line, then issued; nothing is billed twice.
        $this->post("/ops/billing/review/{$search->id}", ['decision' => 'difference', 'reason' => 'Court fee went up'])->assertRedirect();
        $draft = Invoice::where('status', 'draft')->firstOrFail();
        $this->assertSame(['2.00'], $draft->lines()->pluck('amount')->all());
        $this->assertStringStartsWith('Additional third-party fee (Court fee), after invoice '.$first->number, $draft->lines()->first()->description);
        $billing->issue($draft, $this->staff, today()->addDays(30));
        $this->assertSame('invoiced', $search->fresh()->billing_status);
        $this->assertSame(0, $billing->feeDifference($search->fresh()));
        $this->get('/ops/billing/review')->assertSee('No invoiced work waiting');

        // Back to the same fee: no change. A further rise and No Further Charge: settled.
        $this->put($url, ['third_party_fee' => '9.50', 'third_party_note' => 'Court fee']);
        $this->assertSame('invoiced', $search->fresh()->billing_status);
        $this->put($url, ['third_party_fee' => '12.00', 'third_party_note' => 'Court fee']);
        $this->assertSame('changed_after_invoice', $search->fresh()->billing_status);
        $this->post("/ops/billing/review/{$search->id}", ['decision' => 'no_charge', 'reason' => 'Absorbed by us'])->assertSessionHas('status');
        $this->assertSame('invoiced', $search->fresh()->billing_status);
    }

    public function test_fee_changed_on_a_draft_or_while_editing_an_invoice_updates_its_fee_line(): void
    {
        $order = $this->completedCase([18]);
        $billing = app(Billing::class);
        $search = $order->searches()->first();
        $url = "/ops/cases/{$order->uuid}/searches/{$search->id}/fee";
        $draft = $billing->createDraft($this->client->company, today()->toImmutable(), today()->toImmutable(), $this->staff);
        $base = $draft->fresh()->total;

        $this->put($url, ['third_party_fee' => '4.00'])->assertSessionHas('status');
        $this->assertSame('4.00', $draft->lines()->where('kind', 'fee')->value('amount'));
        $this->assertSame(Money::decimal(Money::cents($base) + 400), $draft->fresh()->total);

        // Issue, reopen for editing, change the fee: the open invoice's line follows; issue again.
        $invoice = $billing->issue($draft->fresh(), $this->staff, today()->addDays(30));
        $billing->reopenForEditing($invoice, $this->staff, 'Fee was wrong');
        $this->put($url, ['third_party_fee' => '6.00'])->assertSessionHas('status');
        $this->assertSame('6.00', $invoice->lines()->where('kind', 'fee')->value('amount'));
        $this->assertSame('invoiced', $search->fresh()->billing_status);
        $billing->issue($invoice->fresh(), $this->staff, today()->addDays(30));
        $this->assertSame('invoiced', $search->fresh()->billing_status);
        $this->assertSame(0, $billing->feeDifference($search->fresh()));
    }

    public function test_bill_again_after_reopen_bills_only_the_fee_difference(): void
    {
        $order = $this->completedCase([5]);
        $billing = app(Billing::class);
        $search = $order->searches()->first();
        $search->update(['third_party_fee' => '5.00']);
        $billing->issue($billing->createDraft($this->client->company, today()->toImmutable(), today()->toImmutable(), $this->staff), $this->staff, today()->addDays(30));

        app(CaseProcessing::class)->reopenSearch($search->fresh(), $this->staff, 'Client asked for a re-check');
        $this->put("/ops/cases/{$order->uuid}/searches/{$search->id}/fee", ['third_party_fee' => '8.00']);
        $this->assertSame('reopened_after_invoice', $search->fresh()->billing_status);
        app(CaseProcessing::class)->saveResult($search->fresh(), null, ['record_found' => 'no'], true, $this->staff);
        $this->get('/ops/billing/review')->assertSee('Bill Again')->assertSee('Bill the Difference')->assertSee('+$3.00');

        $this->post("/ops/billing/review/{$search->id}", ['decision' => 'rebill', 'reason' => 'Extra work'])->assertRedirect();
        $rebill = Invoice::where('status', 'draft')->firstOrFail();
        $this->assertSame('3.00', $rebill->lines()->where('kind', 'fee')->value('amount'));
        $this->assertTrue($rebill->lines()->where('kind', 'search')->value('is_rebill'));
    }
}
