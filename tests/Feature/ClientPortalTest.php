<?php

namespace Tests\Feature;

use App\Http\Controllers\Ops\Cases\CaseController;
use App\Http\Controllers\Portal\BulkOrderController;
use App\Http\Controllers\Portal\DashboardController;
use App\Http\Controllers\Portal\OrderController;
use App\Models\ApplicantInvitation;
use App\Models\AuditLog;
use App\Models\ClientUser;
use App\Models\Company;
use App\Models\Document;
use App\Models\Order;
use App\Models\Product;
use App\Models\StaffUser;
use App\Models\SystemSetting;
use App\Notifications\ApplicantFormInvitation;
use App\Services\CaseProcessing;
use App\Services\OrderPlacement;
use App\Services\OrderWorkbook;
use App\Services\Reports;
use App\Support\Audit;
use App\Support\Features;
use App\Support\SimpleXlsx;
use Database\Seeders\ConsentDocumentSeeder;
use Database\Seeders\DefaultFormTemplateSeeder;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClientPortalTest extends TestCase
{
    private ClientUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ConsentDocumentSeeder::class, ProductCatalogSeeder::class, DefaultFormTemplateSeeder::class]);
        Notification::fake();
        config(['mail.default' => 'array']);
        $this->admin = ClientUser::factory()->create();
        $this->admin->assignRole('Client Administrator');
        $this->actingAs($this->admin, 'client');
    }

    private function product(int $legacy): Product
    {
        return Product::where('legacy_id', $legacy)->firstOrFail();
    }

    /** An order already submitted by the applicant (status Requested). */
    private function requestedOrder(array $legacy = [3]): Order
    {
        $order = app(OrderPlacement::class)->place($this->admin->company, $this->admin,
            ['first_name' => 'Jamie', 'last_name' => 'Rivera', 'email' => 'jamie@example.com'],
            collect($legacy)->map(fn ($l) => $this->product($l)->id)->all(), null, 'applicant');
        $order->applicant->update(['national_id' => '123-45-6789', 'id_country' => 'US', 'date_of_birth' => '1990-04-12']);
        $order->entries()->create(['section_key' => 'address', 'data' => ['line1' => '1 Main St', 'city' => 'Atlanta', 'state' => 'GA', 'postal_code' => '30303', 'country_code' => 'US']]);
        $order->entries()->create(['section_key' => 'employment', 'data' => ['employer' => 'Acme', 'position' => 'Nurse', 'city' => 'Atlanta', 'country_code' => 'US', 'start' => '2020-01', 'is_current' => '1', 'may_contact' => 'yes']]);
        $order->transitionTo('requested', 'Submitted by the applicant');

        return $order->fresh();
    }

    // ------------------------------------------------------------------ team (CP-12)

    public function test_team_page_only_lists_the_team(): void
    {
        $this->admin->company->update(['max_users' => 2]);
        $other = ClientUser::factory()->for($this->admin->company)->create(['name' => 'Morgan Lee']);
        $other->assignRole('Client Manager');

        $this->get('/portal/team')->assertRedirect('/portal/company#team');
        $this->get('/portal/company')->assertOk()->assertSee('id="team"', false)->assertSee($this->admin->email)->assertSee('Morgan Lee')->assertSee('2 of 2 active users')
            ->assertSee('Data At Ease sets up your team')
            ->assertDontSee('Send Invitation')->assertDontSee('Deactivate')->assertDontSee('Edit Role')->assertDontSee('Delete');

        // Changes are made by Data At Ease only: the old actions are gone.
        $this->post('/portal/team', ['name' => 'Third', 'email' => 'third@client.test', 'role' => 'Client Manager'])->assertStatus(405);
        $this->put("/portal/team/{$other->id}", ['role' => 'Client Manager', 'is_active' => 0])->assertNotFound();
        $this->put("/portal/team/{$other->id}/access")->assertNotFound();
        $this->delete("/portal/team/{$other->id}")->assertNotFound();
        $this->assertTrue($other->fresh()->is_active);
        $this->assertDatabaseMissing('client_users', ['email' => 'third@client.test']);
    }

    public function test_team_is_isolated_and_limited_to_administrators(): void
    {
        $outsider = ClientUser::factory()->create(['name' => 'Other Company Person']);
        $this->get('/portal/company')->assertOk()->assertDontSee('Other Company Person');

        $manager = ClientUser::factory()->for($this->admin->company)->create();
        $manager->assignRole('Client Manager');
        $this->actingAs($manager, 'client')->get('/portal/team')->assertForbidden();
        $this->actingAs($manager, 'client')->get('/portal/company')->assertForbidden();
    }

    public function test_company_profile_and_allowed_notifications(): void
    {
        $this->get('/portal/company')->assertOk();
        $this->put('/portal/company', ['phone' => '404-555-0199', 'country_code' => 'US', 'notify' => ['notify_search_completed' => 0, 'notify_order_completed' => 1, 'notify_report_reopened' => 1]])->assertRedirect();

        $company = $this->admin->company->fresh();
        $this->assertSame('404-555-0199', $company->phone);
        $this->assertFalse($company->setting('notify_search_completed'));
        $this->assertFalse($company->setting('notify_report_reopened'), 'Only Data At Ease can switch reopen emails on.');
    }

    // ------------------------------------------------------------------ edit while Requested (CP-04)

    public function test_applicant_information_can_be_corrected_while_requested_keeping_the_original(): void
    {
        $order = $this->requestedOrder();
        $entry = $order->entries()->where('section_key', 'employment')->first();
        $entry->update(['original_data' => $entry->data]);

        $this->get("/portal/orders/{$order->uuid}")->assertOk()->assertSee('Edit');
        $this->get("/portal/orders/{$order->uuid}/edit/identity")->assertOk()->assertSee('04/12/1990');
        $this->put("/portal/orders/{$order->uuid}/edit/identity", ['first_name' => 'Jamie', 'last_name' => 'Rivera-Lopez', 'date_of_birth' => '04/12/1990',
            'phone' => '404-555-0101', 'email' => 'jamie@example.com', 'id_country' => 'US'])->assertRedirect("/portal/orders/{$order->uuid}");
        $this->assertSame('Rivera-Lopez', $order->applicant->fresh()->last_name);
        $this->assertSame('123-45-6789', $order->applicant->fresh()->national_id, 'Leaving the SSN empty keeps it.');

        $job = ['employer' => 'Acme Health', 'position' => 'Nurse', 'line1' => '1 Peachtree St', 'postal_code' => '30303', 'city' => 'Atlanta', 'country_code' => 'US', 'start' => '01/2020', 'is_current' => '1', 'may_contact' => 'yes'];
        $this->put("/portal/orders/{$order->uuid}/edit/employment", $job + ['entry_id' => $entry->id])->assertRedirect();
        $this->assertSame('Acme Health', $entry->fresh()->data['employer']);
        $this->assertSame('Acme', $entry->fresh()->original_data['employer'], 'The applicant\'s original answer is kept.');
        $this->assertDatabaseHas('audit_logs', ['event' => 'applicant_information_changed']);
    }

    public function test_searches_can_be_removed_until_data_at_ease_starts_and_added_until_completed(): void
    {
        $order = $this->requestedOrder([3, 5]);
        $education = $this->product(2);

        $this->post("/portal/orders/{$order->uuid}/searches", ['products' => [$education->id]])
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'Education'));
        $this->assertTrue($order->searches()->where('product_id', $education->id)->exists());
        $this->get("/portal/orders/{$order->uuid}")->assertSee('need more information');

        $oig = $order->searches()->where('product_id', $this->product(5)->id)->first();
        $this->delete("/portal/orders/{$order->uuid}/searches/{$oig->id}")->assertRedirect();
        $this->assertSoftDeleted($oig);

        // Ongoing: searches can still be added (they start right away), but none can be removed.
        $order->transitionTo('ongoing', 'Started');
        $this->get("/portal/orders/{$order->uuid}")->assertSee('You can still add searches')->assertSee('Add Searches')
            ->assertDontSee('aria-label="Remove', false);
        $this->post("/portal/orders/{$order->uuid}/searches", ['products' => [$this->product(8)->id]])->assertRedirect();
        $added = $order->searches()->where('product_id', $this->product(8)->id)->firstOrFail();
        $this->assertSame('ongoing', $added->status);
        $this->assertStringContainsString('Added by the client', $added->activity()->first()->note);
        // History: one line, credited to the client user who added it (not to Data At Ease).
        $history = $this->get("/portal/orders/{$order->uuid}")->getContent();
        $history = substr($history, strpos($history, 'id="history"'));
        $this->assertSame(1, substr_count($history, '<strong>Search added</strong> · OFAC Sanctions List'));
        $this->assertStringNotContainsString('Search added x2', $history);
        $this->assertStringContainsString('OFAC Sanctions List · by '.e($this->admin->name), $history);
        $this->delete("/portal/orders/{$order->uuid}/searches/{$added->id}")->assertSessionHas('warning', fn ($m) => str_contains($m, 'can no longer be removed'));
        $this->assertNotSoftDeleted($added);
        $this->get("/portal/orders/{$order->uuid}/edit/identity")->assertRedirect("/portal/orders/{$order->uuid}");

        // Completed: nothing can be added.
        $order->transitionTo('completed', 'Done');
        $this->post("/portal/orders/{$order->uuid}/searches", ['products' => [$this->product(2)->id]])->assertSessionHas('warning');
        $this->get("/portal/orders/{$order->uuid}")->assertSee('This order is completed')->assertDontSee('Add Searches');
    }

    // ------------------------------------------------------------------ invitations and release (CP-06, CP-05b)

    public function test_changing_the_applicant_email_sends_a_new_link_and_kills_the_old_one(): void
    {
        $order = app(OrderPlacement::class)->place($this->admin->company, $this->admin, ['first_name' => 'A', 'last_name' => 'B', 'email' => 'wrong@example.com'], [$this->product(5)->id], null, 'applicant');
        [, $oldToken] = ApplicantInvitation::issue($order);

        $this->put("/portal/orders/{$order->uuid}/email", ['email' => 'Right@Example.com'])->assertRedirect();

        $this->assertSame('right@example.com', $order->applicant->fresh()->email);
        Notification::assertSentOnDemand(ApplicantFormInvitation::class, fn ($n, $c, $notifiable) => array_key_exists('right@example.com', $notifiable->routes['mail']));
        $this->app['auth']->forgetGuards();
        $this->get("/apply/{$oldToken}")->assertSee('Newer Link');
    }

    public function test_blank_release_form_can_be_printed(): void
    {
        $order = app(OrderPlacement::class)->place($this->admin->company, $this->admin, ['first_name' => 'Pat', 'last_name' => 'Lee', 'email' => 'p@example.com'], [$this->product(5)->id], null, 'client');

        $this->get("/portal/orders/{$order->uuid}/release")->assertOk()
            ->assertSee('Disclosure and Authorization')->assertSee('I, Pat Lee, acknowledge receipt')->assertSee('Applicant Full Name (Print)')->assertSee($this->admin->company->name);
    }

    // ------------------------------------------------------------------ bulk upload (CP-03)

    private function orderFile(array $values, string $name = 'order.xlsx'): UploadedFile
    {
        $bytes = SimpleXlsx::write(BulkOrderController::rows($this->admin->company, $values),
            $this->admin->company->bundles()->pluck('name')->all());

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    public function test_order_upload_template_is_one_applicant_per_file_and_is_checked_before_ordering(): void
    {
        $package = $this->admin->company->bundles()->create(['name' => 'Healthcare Hire', 'is_active' => true]);
        $package->products()->sync([$this->product(3)->id, $this->product(5)->id]);

        // The template is a real Excel file made for this company: its packages and the searches, read back by key.
        $response = $this->get('/portal/orders/bulk/template')->assertOk();
        $this->assertStringContainsString('spreadsheetml', $response->headers->get('Content-Type'));
        $path = tempnam(sys_get_temp_dir(), 'tpl');
        file_put_contents($path, $response->getContent());
        $keys = collect(SimpleXlsx::read($path))->pluck('D')->filter()->values();
        $this->assertTrue($keys->contains('first_name') && $keys->contains('package') && $keys->contains('product:'.$this->product(8)->id));
        $zip = new \ZipArchive;
        $zip->open($path);
        $this->assertStringContainsString('Healthcare Hire', $zip->getFromName('xl/worksheets/sheet2.xml'));
        $zip->close();

        $this->get('/portal/orders/bulk')->assertOk()->assertSee('<h1>Batch Order</h1>', false)->assertSee('Download Excel Template')->assertSee('Upload the Filled-In Template');
        $this->get('/portal/orders/new')->assertSee('Batch Order');
        $this->get('/portal/orders')->assertDontSee('Upload Order')->assertDontSee('Batch Order');

        // Problems are listed and nothing can be ordered.
        $this->post('/portal/orders/bulk', ['file' => $this->orderFile(['first_name' => 'Pat', 'email' => 'not-an-email'])])->assertRedirect('/portal/orders/bulk');
        $this->get('/portal/orders/bulk')->assertSee('Last Name is missing.')->assertSee('The email address is not valid.')
            ->assertSee('Choose a package, or choose Yes for at least one search.');
        $this->post('/portal/orders/bulk/confirm')->assertSessionHasErrors('file');
        $this->assertSame(0, Order::count());

        // Searches chosen with Yes: one order, the applicant is emailed.
        $this->post('/portal/orders/bulk', ['file' => $this->orderFile(['first_name' => 'Jamie', 'last_name' => 'Rivera', 'email' => 'Jamie@Example.com',
            'phone' => '4045550101', 'product:'.$this->product(8)->id => 'Yes', 'product:'.$this->product(5)->id => 'yes'])]);
        $this->get('/portal/orders/bulk')->assertSee('Check Before Placing the Order')->assertSee('Jamie Rivera')->assertSee('404-555-0101')->assertSee('OFAC Sanctions List');
        $this->post('/portal/orders/bulk/confirm')->assertRedirect();
        $order = Order::latest('id')->firstOrFail();
        $this->assertSame(['jamie@example.com', null, 'invited'], [$order->applicant->email, $order->client_reference, $order->status]);
        $this->assertEqualsCanonicalizing([$this->product(8)->id, $this->product(5)->id], $order->searches()->pluck('product_id')->all());
        Notification::assertSentOnDemand(ApplicantFormInvitation::class);

        // A package wins over searches marked Yes (and says so); a duplicate email is pointed out.
        $this->post('/portal/orders/bulk', ['file' => $this->orderFile(['first_name' => 'Jamie', 'last_name' => 'Rivera', 'email' => 'jamie@example.com',
            'package' => 'healthcare hire', 'product:'.$this->product(8)->id => 'Yes'])]);
        $this->get('/portal/orders/bulk')->assertSee('A package was chosen, so the searches marked Yes were not added.')
            ->assertSee('There is already an open order for this email address.');
        $this->post('/portal/orders/bulk/confirm');
        $this->assertEqualsCanonicalizing([$this->product(3)->id, $this->product(5)->id], Order::latest('id')->first()->searches()->pluck('product_id')->all());

        // Only the template is accepted.
        $this->post('/portal/orders/bulk', ['file' => UploadedFile::fake()->createWithContent('list.csv', "a,b\n1,2\n")])->assertSessionHasErrors('file');
        $this->post('/portal/orders/bulk', ['file' => UploadedFile::fake()->createWithContent('bad.xlsx', 'not a zip')])->assertSessionHasErrors('file');

        // Notes required for this client.
        $this->admin->company->update(['settings' => ['order_notes_required' => true] + $this->admin->company->settings]);
        $this->post('/portal/orders/bulk', ['file' => $this->orderFile(['first_name' => 'Al', 'last_name' => 'Ng', 'email' => 'al@example.com', 'package' => 'Healthcare Hire'])]);
        $this->get('/portal/orders/bulk')->assertSee('Notes for Data At Ease are required for your company.');
    }

    public function test_the_whole_application_can_come_from_the_excel_file_leaving_only_the_signed_authorization(): void
    {
        Storage::fake('local');
        $employment = Product::where('name', 'Employment Verification')->firstOrFail();
        $education = Product::where('name', 'Education Verification')->firstOrFail();
        $base = ['first_name' => 'Dana', 'last_name' => 'Lee', 'email' => 'dana@example.com', 'phone' => '4045550101',
            'fill_mode' => OrderWorkbook::BY_CLIENT, 'product:'.$employment->id => 'Yes', 'product:'.$education->id => 'Yes',
            'identity.national_id' => '123456789', 'identity.date_of_birth' => '04/12/1990',
            'address.line1' => '1 Main St', 'address.postal_code' => '30303', 'address.country_code' => 'United States', 'address.city' => 'Atlanta', 'address.state' => 'Georgia',
            'employment.1.employer' => 'Acme', 'employment.1.position' => 'Nurse', 'employment.1.line1' => '5 Oak Ave', 'employment.1.postal_code' => '30303',
            'employment.1.city' => 'Atlanta', 'employment.1.state' => 'GA', 'employment.1.is_current' => 'Yes', 'employment.1.start' => '01/2020', 'employment.1.may_contact' => 'Yes',
            'education.1.institution' => 'Stanford University', 'education.1.degree' => "Master's Degree", 'education.1.graduated' => 'Yes', 'education.1.graduation' => '06/2015',
            'education.1.city' => 'Stanford', 'education.1.state' => 'CA'];

        // The template carries the application, with each section's searches named.
        $rows = collect(BulkOrderController::rows($this->admin->company));
        $this->assertTrue($rows->contains(fn ($r) => ($r['cells'][3] ?? null) === 'employment.3.employer'));
        $this->assertTrue($rows->contains(fn ($r) => str_contains($r['cells'][0] ?? '', 'Needed for: Employment Verification')));

        // Problems are listed with the entry and field.
        $this->post('/portal/orders/bulk', ['file' => $this->orderFile(array_merge($base, ['employment.1.employer' => '', 'identity.date_of_birth' => '']))]);
        $this->get('/portal/orders/bulk')->assertSee('Employer 1: Employer:', false)->assertSee('Personal Details: Date of Birth:', false);

        $this->post('/portal/orders/bulk', ['file' => $this->orderFile($base)]);
        $this->get('/portal/orders/bulk')->assertSee('Completed in your file: Personal Details, Current Address, Employment History (1 employer), Education (1 school).')
            ->assertSee('The applicant provided this information.');
        $this->post('/portal/orders/bulk/confirm')->assertSessionHasErrors('confirm');
        $this->post('/portal/orders/bulk/confirm', ['confirm' => '1'])->assertRedirect();
        Notification::assertNothingSent();

        $order = Order::latest('id')->firstOrFail();
        $this->assertSame(['invited', '123-45-6789', '1990-04-12'], [$order->status, $order->applicant->national_id, (string) $order->applicant->date_of_birth]);
        $this->assertSame('GA', $order->entries()->where('section_key', 'address')->first()->data['state']);
        $this->assertSame('2015-06', $order->entries()->where('section_key', 'education')->first()->data['graduation']);
        $this->assertSame(1, $order->entries()->where('section_key', 'employment')->count());

        // Only the signed authorization is left; uploading it moves the order to Requested.
        $this->get("/portal/orders/{$order->uuid}")->assertSee('One Step Left: Signed Disclosure and Authorization')->assertSee('Upload and Submit');
        $this->post("/portal/orders/{$order->uuid}/signed-release", ['file' => UploadedFile::fake()->create('signed.pdf', 50, 'application/pdf')])->assertSessionHasErrors('confirm');
        $this->post("/portal/orders/{$order->uuid}/signed-release", ['file' => UploadedFile::fake()->create('signed.pdf', 50, 'application/pdf'), 'confirm' => '1'])
            ->assertSessionHas('status', 'Signed authorization uploaded. The order is now Requested, and Data At Ease will review it.');
        $this->assertSame('requested', $order->fresh()->status);
        $this->assertTrue($order->documents()->where('category', 'signed_release')->exists());
        // The activity history says how the order arrived and how it was submitted.
        $this->assertSame('Placed through Batch Order', $order->statusHistory()->where('to', 'invited')->value('reason'));
        $placed = AuditLog::where('event', 'order_placed')->where('auditable_id', $order->id)->firstOrFail();
        $this->assertSame(['Batch Order', 'order.xlsx', 'Placed through Batch Order'], [$placed->new_values['channel'], $placed->new_values['file'], $placed->reason]);
        $this->assertStringContainsString('signed authorization uploaded on the order page', $order->statusHistory()->where('to', 'requested')->value('reason'));
        $this->assertContains('Order placed · Batch Order', OrderController::timeline($order->fresh())->map(fn ($e) => $e['title'].($e['detail'] ? ' · '.$e['detail'] : ''))->all());
        $this->get("/portal/orders/{$order->uuid}")->assertDontSee('One Step Left');
    }

    // ------------------------------------------------------------------ list, export, messages, dashboard (CP-09, CP-10, CP-01)

    public function test_orders_can_be_filtered_and_exported_without_sensitive_data(): void
    {
        $order = $this->requestedOrder([3]);
        app(OrderPlacement::class)->place($this->admin->company, $this->admin, ['first_name' => 'Other', 'last_name' => 'Person', 'email' => 'o@example.com'], [$this->product(5)->id], null, 'applicant');

        $this->get('/portal/orders?product='.$this->product(3)->id)->assertSee('Jamie Rivera')->assertDontSee('Other Person');
        $this->get('/portal/orders?from='.now()->addDay()->format('m/d/Y'))->assertDontSee('Jamie Rivera');

        $csv = $this->get('/portal/orders/export')->assertOk()->streamedContent();
        $this->assertStringContainsString($order->reference, $csv);
        $this->assertStringContainsString('Other Person', $csv);
        $this->assertStringNotContainsString('6789', $csv);
        $this->assertStringNotContainsString('1990', $csv);
    }

    public function test_order_page_history_shows_search_events_but_no_consents_or_staff_names(): void
    {
        $order = $this->requestedOrder([3, 5]);
        $order->consents()->create(['page_key' => 'authorization', 'consent_document_version_id' => DB::table('consent_document_versions')->value('id'),
            'text_sha256' => str_repeat('a', 64), 'typed_name' => 'Jamie Rivera', 'signed_at' => now()]);
        $staff = StaffUser::factory()->create(['name' => 'Secret Staffname']);
        $processing = app(CaseProcessing::class);
        $processing->moveToOngoing($order, $staff);
        $oig = $order->searches()->whereHas('product', fn ($q) => $q->where('legacy_id', 5))->first();
        $processing->saveResult($oig, null, ['record_found' => 'no'], true, $staff);
        $processing->addSearches($order->fresh(), [$this->product(8)->id], $staff, 'Client asked for OFAC');
        $processing->reopenSearch($oig->fresh(), $staff, 'Re-check the spelling');

        $page = $this->get("/portal/orders/{$order->uuid}")->assertOk();
        $page->assertDontSee('<h3>Consents</h3>', false)->assertDontSee('Secret Staffname')
            ->assertSee('Search completed')->assertSee('Search added')->assertSee('OFAC Sanctions List')->assertSee('Submitted to Data At Ease')
            ->assertSee('Search reopened')->assertSee('Re-check the spelling')->assertDontSee('Reopened: Re-check'); // shown whether or not the reopen email is on

        // Edits to findings are internal: only the reopen and the new completion show.
        $processing->saveResult($oig->fresh(), null, ['record_found' => 'yes', 'details' => 'Listed'], true, $staff);
        $this->get("/portal/orders/{$order->uuid}")->assertDontSee('Findings updated')->assertSee('Search reopened')->assertDontSee('Secret Staffname');

        // Badge is the last item of each search row, after the PDF button.
        $processing->saveResult($oig->fresh(), null, ['record_found' => 'no'], true, $staff);
        $html = $this->get("/portal/orders/{$order->uuid}")->getContent();
        $this->assertLessThan(strpos($html, 'search-status', strpos($html, '> PDF</a>')), strpos($html, '> PDF</a>'));
    }

    public function test_history_names_who_changed_the_order(): void
    {
        $order = app(OrderPlacement::class)->place($this->admin->company, $this->admin,
            ['first_name' => 'Jamie', 'last_name' => 'Rivera', 'email' => 'jamie@example.com'], [$this->product(5)->id, $this->product(3)->id], null, 'applicant');

        $this->put("/portal/orders/{$order->uuid}/email", ['email' => 'jamie.new@example.com']);
        $order->transitionTo('requested', 'Submitted by the applicant');
        $this->post("/portal/orders/{$order->uuid}/searches", ['products' => [$this->product(8)->id]]);
        $ofac = $order->searches()->where('product_id', $this->product(8)->id)->first();
        $this->delete("/portal/orders/{$order->uuid}/searches/{$ofac->id}");

        $staff = StaffUser::factory()->create(['name' => 'Secret Staffname']);
        $processing = app(CaseProcessing::class);
        $processing->moveToOngoing($order->fresh(), $staff);
        $oig = $order->searches()->where('product_id', $this->product(5)->id)->first();
        $processing->saveResult($oig, null, ['record_found' => 'no'], true, $staff);
        $this->get("/portal/orders/{$order->uuid}/searches/{$oig->id}/report")->assertOk();

        $timeline = OrderController::timeline($order->fresh(['statusHistory', 'company']));
        $lines = $timeline->map(fn ($e) => $e['title'].($e['detail'] ? ' · '.$e['detail'] : ''))->all();
        $name = $this->admin->name;
        foreach (["Applicant's email changed · jamie.new@example.com · by {$name}", "Search added · OFAC Sanctions List · by {$name}",
            "Search removed · OFAC Sanctions List · by {$name}", 'Search completed · OIG Exclusion List (LEIE)',
            "Search report downloaded · OIG Exclusion List (LEIE) · by {$name}", 'Ongoing · Moved to Ongoing', 'Order placed · New Order'] as $expected) {
            $this->assertContains($expected, $lines);
        }
        $this->assertStringNotContainsString('Secret Staffname', implode("\n", $lines));
        $this->assertSame('Search report downloaded', $timeline->first()['title']); // newest first
        $this->get("/portal/orders/{$order->uuid}")->assertSee('Search added')->assertSee('by '.$name);
    }

    public function test_recent_activity_is_grouped_by_order_on_both_dashboards_and_case_history_by_record(): void
    {
        $first = $this->requestedOrder([5]);
        $second = $this->requestedOrder([3, 5]);
        $staff = StaffUser::factory()->create(['name' => 'Secret Staffname']);
        $processing = app(CaseProcessing::class);
        $processing->moveToOngoing($second, $staff);
        $oig = $second->searches()->where('product_id', $this->product(5)->id)->first();
        $processing->saveResult($oig, null, ['record_found' => 'no'], true, $staff);

        // Client dashboard: one group per order, newest activity first, no staff names.
        $groups = DashboardController::activity($this->admin->company);
        $this->assertSame([$second->id, $first->id], $groups->pluck('order.id')->all());
        $this->assertSame('Search completed', $groups->first()['lines']->first()['title']);
        $this->get('/portal')->assertOk()->assertSee($second->reference)->assertSee('Search completed')->assertDontSee('Secret Staffname');

        // Operations dashboard: grouped by order too.
        $this->app['auth']->forgetGuards();
        $this->signInStaff();
        $opsGroups = \App\Http\Controllers\Ops\DashboardController::groupedActivity();
        $this->assertSame($second->id, $opsGroups->first()['order']->id);
        $this->get('/ops')->assertOk()->assertSee($second->reference)->assertSee('Findings');

        // Case history: grouped by what changed.
        $titles = CaseController::historyGroups($second)->pluck('title')->all();
        $this->assertContains('Search: OIG Exclusion List (LEIE)', $titles);
        $this->assertContains('Case', $titles);
        $this->get("/ops/cases/{$second->uuid}?tab=history")->assertOk()->assertSee('Search: OIG Exclusion List (LEIE)');
    }

    public function test_clients_and_applicants_never_see_consent_version_numbers(): void
    {
        $order = $this->requestedOrder();
        $order->consents()->create(['page_key' => 'authorization', 'consent_document_version_id' => DB::table('consent_document_versions')->value('id'),
            'text_sha256' => str_repeat('a', 64), 'typed_name' => 'Jamie Rivera', 'signed_at' => now()]);
        foreach (["/portal/orders/{$order->uuid}", "/portal/orders/{$order->uuid}/release"] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/version\s*\d|\(v\d+\)/i', strip_tags($html), $url);
        }
        $pdf = view('reports.authorization', ['order' => $order, 'consents' => $order->consents()->with('version.document')->get(), 'release' => null, 'title' => 'Signed authorization', 'generatedAt' => now()])->render();
        $this->assertDoesNotMatchRegularExpression('/version\s*\d/i', strip_tags($pdf));
    }

    public function test_orders_list_shows_order_id_first_and_search_names(): void
    {
        $order = $this->requestedOrder([3, 5]);
        $html = $this->get('/portal/orders')->assertOk()->assertSee('OIG Exclusion List (LEIE)')->assertSee('Employment Verification')->getContent();
        $headers = [];
        preg_match_all('/<th>(.*?)<\/th>/', $html, $headers);
        $this->assertSame(['Order ID', 'Applicant', 'Searches', 'Order Date', 'Status'], $headers[1]);
        $csv = $this->get('/portal/orders/export')->streamedContent();
        $this->assertStringStartsWith("\u{FEFF}\"Order ID\",", $csv);
        $this->assertStringContainsString('Order date', $csv);
    }

    public function test_order_ids_are_short_and_numbered_per_client(): void
    {
        $this->assertSame(['A', 'B', 'Z', 'AA', 'AB', 'ZZ', 'AAA'], array_map([Company::class, 'codeFor'], [1, 2, 26, 27, 28, 702, 703]));

        $other = ClientUser::factory()->create();
        $mine = $this->admin->company;
        $theirs = $other->company;
        $this->assertSame(Company::codeFor($mine->id), $mine->fresh()->order_code);

        $first = $this->requestedOrder([5]);
        $second = $this->requestedOrder([5]);
        $elsewhere = app(OrderPlacement::class)->place($theirs, $other, ['first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.com'], [$this->product(5)->id], null, 'applicant');

        $this->assertSame('DAE-'.$mine->fresh()->order_code.'-1', $first->reference);
        $this->assertSame('DAE-'.$mine->fresh()->order_code.'-2', $second->reference);
        $this->assertSame('DAE-'.$theirs->fresh()->order_code.'-1', $elsewhere->reference);
        $this->assertSame(3, $mine->fresh()->next_order_number);

        // A deleted order's number is never reused.
        $second->delete();
        $this->assertSame('DAE-'.$mine->fresh()->order_code.'-3', $this->requestedOrder([5])->reference);
    }

    public function test_messages_are_switched_off_by_default(): void
    {
        $order = $this->requestedOrder();
        $this->get("/portal/orders/{$order->uuid}")->assertOk()->assertDontSee('New message')->assertDontSee('id="messages"', false);
        $this->post("/portal/orders/{$order->uuid}/messages", ['body' => 'Hello'])->assertNotFound();
        $this->assertSame(0, $order->messages()->count());

        $staff = $this->signInStaff();
        $this->get("/ops/cases/{$order->uuid}?tab=notes")->assertOk()->assertDontSee('Reply to the client');
        $this->post("/ops/cases/{$order->uuid}/messages", ['body' => 'Hello'])->assertNotFound();

        // Super Admin can switch them back on.
        $this->put('/ops/settings', ['client_messages' => 1, 'reason' => 'Clients asked for messages'])->assertRedirect();
        $this->assertTrue(Features::clientMessages());
    }

    public function test_messages_hide_staff_names_and_show_on_the_dashboard(): void
    {
        SystemSetting::put('client_messages', true);
        $order = $this->requestedOrder();
        $this->post("/portal/orders/{$order->uuid}/messages", ['body' => 'Please also check the second employer.'])->assertRedirect();

        $staff = StaffUser::factory()->create(['name' => 'Secret Staffname']);
        $order->messages()->create(['author_type' => 'staff_user', 'author_id' => $staff->id, 'body' => 'Noted, we will check it.']);

        $this->get('/portal')->assertDontSee('New message from Data At Ease'); // round 25: not part of Needs Your Attention
        $this->get("/portal/orders/{$order->uuid}")->assertSee('Noted, we will check it.')->assertSee('Data At Ease')->assertDontSee('Secret Staffname');
        $this->assertNotNull($order->messages()->where('author_type', 'staff_user')->first()->read_by_client_at);
    }

    public function test_dashboard_lists_expired_invitations(): void
    {
        $order = app(OrderPlacement::class)->place($this->admin->company, $this->admin, ['first_name' => 'Late', 'last_name' => 'Starter', 'email' => 'l@example.com'], [$this->product(5)->id], null, 'applicant');
        ApplicantInvitation::issue($order);
        $this->travel(15)->days();

        $this->get('/portal')->assertOk()->assertSee('Late Starter')->assertSee('Invitation link has expired');
    }

    public function test_needs_your_attention_covers_slow_applicants_new_files_and_ready_reports_and_can_be_dismissed(): void
    {
        Storage::fake('local');
        $place = fn (string $first) => app(OrderPlacement::class)->place($this->admin->company, $this->admin, ['first_name' => $first, 'last_name' => 'Case', 'email' => strtolower($first).'@example.com'], [$this->product(5)->id], null, 'applicant');
        $quiet = $place('Quiet');
        ApplicantInvitation::issue($quiet);
        $started = $place('Started');
        ApplicantInvitation::issue($started)[0]->update(['opened_at' => now()]);
        $stalled = $place('Stalled');
        ApplicantInvitation::issue($stalled)[0]->update(['opened_at' => now()]);

        // Within 24 hours nothing is listed yet.
        $this->get('/portal')->assertDontSee('Applicant has not opened the form link yet');
        $this->travel(2)->days();
        $stalled->invitations()->first()->update(['opened_at' => now()->subDays(2)]);
        $this->get('/portal')->assertSee('Applicant has not opened the form link yet')->assertSee('Applicant started the form but has not finished it');
        $this->travel(2)->days();
        $this->get('/portal')->assertSee('Applicant opened the form more than 3 days ago but has not finished it');

        // A file shared by Data At Ease stays listed until someone opens it.
        $done = $this->requestedOrder();
        $staff = StaffUser::factory()->create();
        $doc = Document::store($done, UploadedFile::fake()->create('court-record.pdf', 20, 'application/pdf'), 'shared_by_staff', $staff);
        $this->get('/portal')->assertSee('New file from Data At Ease: court-record.pdf');
        $this->get("/portal/orders/{$done->uuid}/documents/{$doc->uuid}")->assertOk();
        $this->get('/portal')->assertDontSee('New file from Data At Ease: court-record.pdf');

        // A completed report stays listed until it is downloaded (or dismissed).
        $done->forceFill(['status' => 'completed', 'completed_at' => now()])->save();
        $this->get('/portal')->assertSee('Report completed and ready to download');
        $item = collect(DashboardController::attention($this->admin->company, $this->admin))->firstWhere('tone', 'success');
        $this->postJson('/portal/dashboard/attention/dismiss', ['key' => $item['key']])->assertOk();
        $this->get('/portal')->assertDontSee('Report completed and ready to download');
        $this->post('/portal/dashboard/attention/dismiss', ['key' => 'bad key!'])->assertSessionHasErrors('key');
        // Dismissing is per person.
        $colleague = ClientUser::factory()->for($this->admin->company)->create();
        $colleague->assignRole('Client Administrator');
        $this->assertNotNull(collect(DashboardController::attention($this->admin->company, $colleague))->firstWhere('tone', 'success'));
    }

    public function test_client_pages_never_show_turnaround(): void
    {
        $order = $this->requestedOrder();
        $this->product(3)->update(['turnaround_days' => 5]);

        foreach (['/portal', '/portal/orders', "/portal/orders/{$order->uuid}"] as $url) {
            $this->get($url)->assertOk()->assertDontSee('turnaround', false)->assertDontSee('business days', false)->assertDontSee('ETA', false);
        }
    }

    public function test_in_progress_findings_are_shown_to_the_client_and_in_the_progress_report_as_not_final(): void
    {
        $order = $this->requestedOrder([3, 5]);
        $staff = StaffUser::factory()->create();
        $processing = app(CaseProcessing::class);
        $processing->moveToOngoing($order, $staff);
        $oig = $order->searches()->whereHas('product', fn ($q) => $q->where('legacy_id', 5))->first();
        $processing->saveResult($oig, null, ['record_found' => 'yes', 'details' => 'Draft note about a listing'], false, $staff);

        $this->get("/portal/orders/{$order->uuid}")->assertOk()
            ->assertSee('View Findings')->assertSee('(In Progress)')->assertSee('In Progress, Not Final.')->assertSee('Draft note about a listing');

        $this->get("/portal/orders/{$order->uuid}/progress-report")->assertOk();
        $html = view('reports.full', ['order' => $order->fresh(), 'searches' => $order->searches()->with(['product.resultFields', 'results.entry'])->get(),
            'title' => 'Employment Screening Progress Report', 'progress' => true, 'rightsPages' => [], 'reports' => app(Reports::class)])->render();
        $this->assertStringContainsString('In-Progress Search Details', $html);
        $this->assertStringContainsString('In Progress, Not Final', $html);
        $this->assertStringContainsString('Draft note about a listing', $html);

        // Once completed the findings are final: no in-progress note.
        $processing->saveResult($oig->fresh(), $oig->results()->first()?->entry, ['record_found' => 'yes', 'details' => 'Draft note about a listing'], true, $staff);
        $this->get("/portal/orders/{$order->uuid}")->assertDontSee('In Progress, Not Final.');
    }

    public function test_a_browser_signed_in_to_both_areas_credits_portal_actions_to_the_client(): void
    {
        $order = $this->requestedOrder([3]);
        $order->transitionTo('ongoing', 'Started');
        $staff = $this->signInStaff(); // same browser, also signed in to the Operations Console
        $this->actingAs($this->admin, 'client');

        $this->post("/portal/orders/{$order->uuid}/searches", ['products' => [$this->product(8)->id]])->assertRedirect();
        $log = AuditLog::where('event', 'searches_added')->latest('id')->first();
        $this->assertSame(['client', $this->admin->name], [$log->actor_type, $log->actor_name]);
        $this->get("/portal/orders/{$order->uuid}")->assertSee('OFAC Sanctions List · by '.e($this->admin->name), false)->assertDontSee('by Data At Ease');

        // A row recorded before this fix under the staff member is read as the client who signed in from that browser.
        AuditLog::create(['actor_type' => 'client', 'actor_id' => $this->admin->id, 'actor_name' => $this->admin->name, 'event' => 'login',
            'ip_address' => '203.0.113.9', 'user_agent' => 'Old Browser', 'created_at' => now()->subMinutes(5)]);
        AuditLog::create(['actor_type' => 'staff', 'actor_id' => $staff->id, 'actor_name' => $staff->name, 'event' => 'searches_added',
            'auditable_type' => 'order', 'auditable_id' => $order->id, 'order_id' => $order->id, 'company_id' => $order->company_id,
            'new_values' => ['searches' => ['Imaginary Search']], 'ip_address' => '203.0.113.9', 'user_agent' => 'Old Browser',
            'url' => 'https://example.com/data/portal/orders/'.$order->uuid.'/searches', 'created_at' => now()]);
        $this->get("/portal/orders/{$order->uuid}")->assertSee('Imaginary Search · by '.e($this->admin->name), false)->assertDontSee('by Data At Ease');
        $this->app['auth']->forgetGuards();
        $this->actingAs($staff, 'staff')->get("/ops/cases/{$order->uuid}?tab=history")->assertOk()->assertSee('Client user');
    }

    public function test_orders_can_be_sorted_in_the_portal_and_filtered_and_sorted_in_the_work_queues(): void
    {
        $a = $this->requestedOrder();
        $a->applicant->update(['first_name' => 'Zed', 'last_name' => 'Young']);
        $b = $this->requestedOrder();
        $b->applicant->update(['first_name' => 'Amy', 'last_name' => 'Adams']);
        $b->transitionTo('ongoing', 'Started');

        $names = fn ($r) => $r->viewData('orders')->getCollection()->map(fn ($o) => $o->applicant->last_name)->values()->all();
        $this->assertSame(['Adams', 'Young'], $names($this->get('/portal/orders')->assertOk()->assertSee('Sort: Newest First')));
        $this->assertSame(['Young', 'Adams'], $names($this->get('/portal/orders?sort=oldest')));
        $this->assertSame(['Adams', 'Young'], $names($this->get('/portal/orders?sort=applicant')));
        $this->assertSame(['Young', 'Adams'], $names($this->get('/portal/orders?sort=status'))); // requested before ongoing
        $this->get('/portal/orders?sort=nonsense')->assertOk()->assertViewHas('sort', 'newest');

        $staff = $this->signInStaff();
        $this->assertSame(['Young', 'Adams'], $names($this->get('/ops/cases?queue=all&sort=oldest')->assertOk()->assertSee('Sort: Queue Default')->assertSee('More Filters')));
        $this->assertSame(['Adams', 'Young'], $names($this->get('/ops/cases?queue=all&sort=applicant')));
        $this->assertSame(['Adams'], $names($this->get('/ops/cases?queue=all&product='.$this->product(3)->id.'&q=Adams')));
        $this->assertSame([], $names($this->get('/ops/cases?queue=all&ordered_from='.now()->addDay()->format('m/d/Y'))));
        $this->assertCount(2, $names($this->get('/ops/cases?queue=all&ordered_from='.now()->format('m/d/Y').'&ordered_until='.now()->format('m/d/Y'))));
    }

    public function test_repeated_activity_is_one_line_with_a_count_on_both_dashboards(): void
    {
        $order = $this->requestedOrder();
        $staff = $this->signInStaff();
        foreach ([$staff, $staff, $this->admin] as $who) {
            Audit::event('report_downloaded', $order, ['type' => 'full'], actor: $who);
        }
        $html = $this->get('/ops')->assertOk()->assertSee('Report downloaded x3')->getContent();
        $this->assertSame(1, substr_count($html, 'Report downloaded'));
        $this->assertStringContainsString(e($this->admin->name).' and '.e($staff->name).' · Latest ', $html); // newest first

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin, 'client');
        Audit::event('report_downloaded', $order, ['type' => 'progress'], actor: $this->admin);
        Audit::event('report_downloaded', $order, ['type' => 'progress'], actor: $this->admin);
        $portal = $this->get('/portal')->assertOk()->getContent();
        $this->assertSame(1, substr_count($portal, 'Progress report downloaded'));
        $this->assertStringContainsString('Progress report downloaded x2', $portal);
    }
}
