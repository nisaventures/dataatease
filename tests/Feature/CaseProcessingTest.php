<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ClientUser;
use App\Models\Company;
use App\Models\Document;
use App\Models\Holiday;
use App\Models\Order;
use App\Models\Product;
use App\Models\SearchActivity;
use App\Models\StaffUser;
use App\Models\SystemSetting;
use App\Services\OrderPlacement;
use App\Services\Reports;
use App\Support\BusinessDays;
use Carbon\CarbonImmutable;
use Database\Seeders\ConsentDocumentSeeder;
use Database\Seeders\DefaultFormTemplateSeeder;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CaseProcessingTest extends TestCase
{
    private StaffUser $staff;

    private ClientUser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ConsentDocumentSeeder::class, ProductCatalogSeeder::class, DefaultFormTemplateSeeder::class]);
        Notification::fake();
        Storage::fake('local');
        $this->client = ClientUser::factory()->create();
        $this->client->assignRole('Client Administrator');
        $this->staff = $this->signInStaff();
    }

    private function product(int $legacy): Product
    {
        return Product::where('legacy_id', $legacy)->firstOrFail();
    }

    /** A submitted case with an OIG search and an employment verification for two employers. */
    private function requestedCase(array $legacy = [5, 3]): Order
    {
        $order = app(OrderPlacement::class)->place($this->client->company, $this->client,
            ['first_name' => 'Jamie', 'last_name' => 'Rivera', 'email' => 'jamie@example.com'],
            collect($legacy)->map(fn ($l) => $this->product($l)->id)->all(), null, 'applicant');
        $order->applicant->update(['national_id' => '123-45-6789', 'id_country' => 'US', 'date_of_birth' => '1990-04-12']);
        $order->entries()->create(['section_key' => 'employment', 'data' => ['employer' => 'Acme', 'position' => 'Nurse', 'start' => '2020-01', 'is_current' => '1']]);
        $order->entries()->create(['section_key' => 'employment', 'data' => ['employer' => 'Globex', 'position' => 'Aide', 'start' => '2017-01', 'end' => '2019-12']]);
        $order->consents()->create(['page_key' => 'authorization', 'consent_document_version_id' => DB::table('consent_document_versions')->value('id'),
            'text_sha256' => str_repeat('a', 64), 'typed_name' => 'Jamie Rivera', 'signed_at' => now(), 'ip_address' => '203.0.113.5']);
        $order->forceFill(['submitted_at' => now(), 'requested_at' => now()])->save();
        $order->transitionTo('requested', 'Submitted by the applicant');

        return $order->fresh();
    }

    private function search(Order $order, int $legacy)
    {
        return $order->searches()->where('product_id', $this->product($legacy)->id)->firstOrFail();
    }

    public function test_staff_add_and_remove_searches_on_a_pending_case_and_see_why_when_it_fails(): void
    {
        $order = app(OrderPlacement::class)->place($this->client->company, $this->client,
            ['first_name' => 'Pat', 'last_name' => 'Pending', 'email' => 'pat@example.com'], [$this->product(5)->id], null, 'applicant');
        $this->assertSame('invited', $order->status);
        $url = "/ops/cases/{$order->uuid}";

        // Mistakes are explained inside the open panel instead of disappearing.
        $this->from($url)->post("{$url}/searches", ['reason' => 'ok']);
        $this->get($url)->assertSee('Select at least one search to add.')->assertSee('A case needs at least one search.');

        $this->from($url)->post("{$url}/searches", ['products' => [$this->product(8)->id], 'reason' => 'Client asked for OFAC'])->assertSessionHas('status');
        $this->assertSame(['requested'], $order->searches()->pluck('status')->unique()->all());

        $oig = $this->search($order, 5);
        $this->from($url)->delete("{$url}/searches/{$oig->id}", ['reason' => 'no'])->assertSessionHasErrorsIn('removeSearch', ['reason']);
        $this->from($url)->delete("{$url}/searches/{$oig->id}", ['reason' => 'Not needed any more'])->assertSessionHas('status');
        $this->assertSame([$this->product(8)->id], $order->searches()->pluck('product_id')->all());

        $ofac = $this->search($order, 8);
        $this->from($url)->delete("{$url}/searches/{$ofac->id}", ['reason' => 'Remove the last one'])->assertSessionHasErrorsIn('removeSearch', ['search']);
    }

    public function test_business_days_skip_weekends_and_holidays(): void
    {
        Holiday::create(['date' => '2026-12-25', 'name' => 'Christmas Day']);
        // Wednesday 23 Dec → Tuesday 29 Dec: Thu 24, (Fri 25 holiday), Mon 28, Tue 29 = 3
        $this->assertSame(3, BusinessDays::between(CarbonImmutable::parse('2026-12-23 09:00'), CarbonImmutable::parse('2026-12-29 17:00')));
        $this->assertSame(0, BusinessDays::between(CarbonImmutable::parse('2026-12-26 09:00'), CarbonImmutable::parse('2026-12-27 17:00')));
    }

    public function test_queues_and_bulk_move_to_ongoing(): void
    {
        $order = $this->requestedCase();

        $this->get('/ops/cases')->assertOk()->assertSee('Jamie Rivera');
        $this->get('/ops/cases?queue=ongoing')->assertDontSee('Jamie Rivera');

        $this->post('/ops/cases/bulk', ['orders' => [$order->uuid], 'action' => 'ongoing'])->assertSessionHas('status');
        $this->assertSame('ongoing', $order->fresh()->status);
        $this->assertSame(['ongoing'], $order->searches()->pluck('status')->unique()->values()->all());
        $this->assertSame(2, SearchActivity::where('action', 'started')->where('staff_user_id', $this->staff->id)->count());

        $this->post('/ops/cases/bulk', ['orders' => [$order->uuid], 'action' => 'assign', 'assignee' => $this->staff->id]);
        $this->assertSame($this->staff->id, $order->fresh()->assigned_to);
        $this->get('/ops/cases?queue=mine')->assertSee('Jamie Rivera');
    }

    public function test_client_can_never_move_a_case_to_ongoing(): void
    {
        $order = $this->requestedCase();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->client, 'client')->post("/ops/cases/{$order->uuid}/ongoing")->assertRedirect('/ops/login');
        $this->assertSame('requested', $order->fresh()->status);
    }

    public function test_save_and_complete_flow_completes_search_then_case(): void
    {
        $order = $this->requestedCase();
        $this->post("/ops/cases/{$order->uuid}/ongoing");
        $oig = $this->search($order, 5);
        $emp = $this->search($order, 3);
        [$acme, $globex] = $order->entries()->orderBy('id')->get()->all();

        $this->get("/ops/cases/{$order->uuid}")->assertOk()->assertSee('OIG Exclusion List');
        $this->get("/ops/cases/{$order->uuid}/searches/{$oig->id}")->assertOk()->assertSee('Save &amp; Complete', false);

        // Save & Complete needs the required fields; Save & Keep Going does not.
        $this->post("/ops/cases/{$order->uuid}/searches/{$oig->id}/results", ['save' => 'complete', 'fields' => []])->assertSessionHasErrors('record_found');
        $this->post("/ops/cases/{$order->uuid}/searches/{$oig->id}/results", ['save' => 'ongoing', 'fields' => ['details' => 'Checked LEIE']])->assertSessionHasNoErrors();
        $this->assertSame('ongoing', $oig->fresh()->status);

        $this->post("/ops/cases/{$order->uuid}/searches/{$oig->id}/results", ['save' => 'complete', 'fields' => ['record_found' => 'no', 'details' => 'No match in LEIE'], 'reason' => 'Added the LEIE result'])->assertSessionHasNoErrors();
        $this->assertSame('completed', $oig->fresh()->status);
        $this->assertFalse($oig->fresh()->record_found);
        $this->assertSame('ongoing', $order->fresh()->status, 'The case waits for the other search.');

        // Per-entry: one result per employer; the search completes when both are final.
        $verified = ['was_employed' => 'yes', 'position' => 'Nurse', 'start' => '01/06/2020', 'end__current' => '1', 'comment' => 'Dates and title confirmed'];
        $this->post("/ops/cases/{$order->uuid}/searches/{$emp->id}/results", ['save' => 'complete', 'entry_id' => $acme->id, 'fields' => $verified])->assertSessionHasNoErrors();
        $acmeResult = $emp->results()->where('applicant_entry_id', $acme->id)->first();
        $this->assertSame(['present', '2020-01-06'], [$acmeResult->data['end'], $acmeResult->data['start']], '"Currently employed" is saved instead of an end date.');
        $this->assertSame('Currently employed', Reports::displayValue($acmeResult->data['end']));
        $this->assertSame('ongoing', $emp->fresh()->status);
        $this->post("/ops/cases/{$order->uuid}/searches/{$emp->id}/results", ['save' => 'complete', 'entry_id' => $globex->id, 'fields' => ['was_employed' => 'yes', 'end' => '06/30/2019', 'comment' => 'End date 2019-06']])->assertSessionHasNoErrors();

        $this->assertSame('completed', $emp->fresh()->status);
        $this->assertTrue($emp->fresh()->record_found);
        $order->refresh();
        $this->assertSame('completed', $order->status);
        $this->assertNotNull($order->completed_at);
        $this->assertSame($this->staff->id, $emp->fresh()->completed_by);

        // Findings are encrypted at rest and not copied into the audit history.
        $this->assertStringNotContainsString('No match in LEIE', DB::table('search_results')->where('order_search_id', $oig->id)->value('data'));
        $this->assertFalse(AuditLog::where('new_values', 'like', '%No match in LEIE%')->exists());
    }

    public function test_completing_the_only_search_of_a_requested_case_completes_the_case(): void
    {
        // Live case DAE-A-2: the search was completed while the case was still Requested,
        // then the case was moved to Ongoing and stayed there.
        $order = $this->requestedCase([5]);
        $oig = $this->search($order, 5);

        $this->post("/ops/cases/{$order->uuid}/searches/{$oig->id}/results", ['save' => 'complete', 'fields' => ['record_found' => 'no']])->assertSessionHasNoErrors();

        $this->assertSame('completed', $oig->fresh()->status);
        $order->refresh();
        $this->assertSame('completed', $order->status);
        $this->assertNotNull($order->ongoing_at);
        $this->assertSame(['invited', 'requested', 'ongoing', 'completed'], $order->statusHistory()->reorder('id')->pluck('to')->all());
        $this->get('/ops/cases?queue=ongoing')->assertDontSee('Jamie Rivera');
    }

    public function test_move_to_ongoing_completes_a_case_whose_searches_are_all_done(): void
    {
        $order = $this->requestedCase([5]);
        $order->searches()->update(['status' => 'completed', 'completed_at' => now(), 'completed_by' => $this->staff->id]);

        $this->post('/ops/cases/bulk', ['orders' => [$order->uuid], 'action' => 'ongoing'])->assertSessionHas('status');

        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_editing_completed_findings_needs_a_reason_and_reopens_the_case(): void
    {
        $order = $this->requestedCase([5]);
        $this->post("/ops/cases/{$order->uuid}/ongoing");
        $oig = $this->search($order, 5);
        $this->post("/ops/cases/{$order->uuid}/searches/{$oig->id}/results", ['save' => 'complete', 'fields' => ['record_found' => 'no']]);
        $this->assertSame('completed', $order->fresh()->status);

        $this->post("/ops/cases/{$order->uuid}/searches/{$oig->id}/results", ['save' => 'ongoing', 'fields' => ['record_found' => 'yes']])->assertSessionHasErrors('reason');
        $this->post("/ops/cases/{$order->uuid}/searches/{$oig->id}/results", ['save' => 'ongoing', 'fields' => ['record_found' => 'yes'], 'reason' => 'Possible match found on re-check']);

        $this->assertSame('ongoing', $oig->fresh()->status);
        $this->assertSame('ongoing', $order->fresh()->status, 'The case follows its searches.');
        $this->assertSame(1, $order->fresh()->reopen_count);
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'search_result', 'reason' => 'Possible match found on re-check']);
    }

    public function test_reopen_search_and_case_and_reports_follow(): void
    {
        $order = $this->requestedCase([5]);
        $this->post("/ops/cases/{$order->uuid}/ongoing");
        $oig = $this->search($order, 5);
        $this->post("/ops/cases/{$order->uuid}/searches/{$oig->id}/results", ['save' => 'complete', 'fields' => ['record_found' => 'no']]);

        $this->get("/ops/cases/{$order->uuid}/report")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get("/ops/cases/{$order->uuid}/searches/{$oig->id}/report")->assertOk();

        $this->post("/ops/cases/{$order->uuid}/searches/{$oig->id}/reopen", [])->assertSessionHasErrors('reason');
        $this->post("/ops/cases/{$order->uuid}/searches/{$oig->id}/reopen", ['reason' => 'Client asked for a re-check'])->assertRedirect();
        $this->assertSame('ongoing', $order->fresh()->status);

        // Reports are unavailable while reopened (RP-04).
        $this->get("/ops/cases/{$order->uuid}/report")->assertNotFound();
        $this->get("/ops/cases/{$order->uuid}/searches/{$oig->id}/report")->assertNotFound();
        $this->assertDatabaseHas('search_activity', ['order_search_id' => $oig->id, 'action' => 'reopened', 'note' => 'Client asked for a re-check']);
    }

    public function test_reopening_the_case_keeps_completed_searches_completed(): void
    {
        $order = $this->requestedCase([5, 6]);
        $this->post("/ops/cases/{$order->uuid}/ongoing");
        $oig = $this->search($order, 5);
        $sam = $this->search($order, 6);
        foreach ([$oig, $sam] as $search) {
            $this->post("/ops/cases/{$order->uuid}/searches/{$search->id}/results", ['save' => 'complete', 'fields' => ['record_found' => 'no']]);
        }
        $this->assertSame('completed', $order->fresh()->status);

        $this->post("/ops/cases/{$order->uuid}/reopen", ['reason' => 'Client wants another search'])->assertSessionHas('status');

        $order->refresh();
        $this->assertSame('ongoing', $order->status);
        $this->assertSame(1, $order->reopen_count);
        $this->assertSame(['completed'], $order->searches()->pluck('status')->unique()->values()->all(), 'Searches are not reopened with the case.');
        $this->assertFalse(SearchActivity::where('action', 'reopened')->exists());
        $this->get("/ops/cases/{$order->uuid}/report")->assertNotFound();

        // Nothing to change after all: the case can be completed again.
        $this->get("/ops/cases/{$order->uuid}")->assertOk()->assertSee('Mark Report As Complete');
        $this->post("/ops/cases/{$order->uuid}/complete")->assertSessionHas('status', 'Report marked as complete.');
        $this->assertSame('completed', $order->fresh()->status);

        // With an open search the case cannot be completed by hand.
        $this->post("/ops/cases/{$order->uuid}/reopen", ['reason' => 'Re-check OIG']);
        $this->post("/ops/cases/{$order->uuid}/searches/{$oig->id}/reopen", ['reason' => 'Re-check OIG']);
        $this->post("/ops/cases/{$order->uuid}/complete")->assertSessionHas('warning');
        $this->assertSame('ongoing', $order->fresh()->status);
        $this->assertSame('completed', $sam->fresh()->status);
    }

    public function test_staff_add_and_remove_searches_at_any_status_with_a_reason(): void
    {
        $order = $this->requestedCase([5]);
        $this->post("/ops/cases/{$order->uuid}/ongoing");
        $oig = $this->search($order, 5);
        $this->post("/ops/cases/{$order->uuid}/searches/{$oig->id}/results", ['save' => 'complete', 'fields' => ['record_found' => 'no']]);
        $this->assertSame('completed', $order->fresh()->status);

        $sam = $this->product(6);
        $this->post("/ops/cases/{$order->uuid}/searches", ['products' => [$sam->id]])->assertSessionHasErrorsIn('addSearches', ['reason']);
        $this->post("/ops/cases/{$order->uuid}/searches", ['products' => [$sam->id], 'reason' => 'Client requested SAM too']);
        $this->assertSame('ongoing', $order->fresh()->status, 'Adding a search to a completed case reopens it.');

        $added = $this->search($order, 6);
        $this->delete("/ops/cases/{$order->uuid}/searches/{$added->id}", ['reason' => 'Added by mistake']);
        $this->assertSoftDeleted($added);
        $this->assertSame('completed', $order->fresh()->status, 'Removing the only open search completes the case again.');
    }

    public function test_staff_edit_applicant_information_keeping_the_original(): void
    {
        $order = $this->requestedCase();
        $entry = $order->entries()->first();
        $entry->update(['original_data' => $entry->data]);

        $this->put("/ops/cases/{$order->uuid}/applicant/employment", ['entry_id' => $entry->id, 'employer' => 'Acme Health', 'position' => 'Nurse', 'line1' => '1 Peachtree St', 'postal_code' => '30303', 'city' => 'Atlanta', 'country_code' => 'US', 'start' => '01/2020', 'is_current' => '1', 'may_contact' => 'yes'])
            ->assertSessionHasErrors('reason');
        $this->put("/ops/cases/{$order->uuid}/applicant/employment", ['entry_id' => $entry->id, 'employer' => 'Acme Health', 'position' => 'Nurse', 'line1' => '1 Peachtree St', 'postal_code' => '30303', 'city' => 'Atlanta', 'country_code' => 'US', 'start' => '01/2020', 'is_current' => '1', 'may_contact' => 'yes', 'reason' => 'Employer confirmed legal name'])
            ->assertRedirect();
        $this->assertSame('Acme Health', $entry->fresh()->data['employer']);
        $this->assertSame('Acme', $entry->fresh()->original_data['employer']);
        $this->get("/ops/cases/{$order->uuid}?tab=applicant")->assertSee('(applicant: Acme)');
    }

    public function test_full_ssn_is_shown_only_on_request_and_logged(): void
    {
        $order = $this->requestedCase();
        $this->get("/ops/cases/{$order->uuid}?tab=applicant")->assertSee('***-**-6789')->assertDontSee('123-45-6789');
        $this->postJson("/ops/cases/{$order->uuid}/reveal-id")->assertOk()->assertJson(['value' => '123-45-6789']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'national_id_viewed', 'actor_id' => $this->staff->id]);
    }

    public function test_older_ssns_and_phones_without_a_country_are_shown_in_the_standard_format(): void
    {
        $order = $this->requestedCase();
        // As stored before the format rules, or imported: digits only, no ID country, typed as a generic ID.
        $order->applicant->forceFill(['national_id' => '987654321', 'national_id_last4' => '4321', 'national_id_type' => 'national_id', 'id_country' => null])->saveQuietly();
        DB::table('applicants')->where('id', $order->applicant_id)->update(['phone' => '(404)5551234']);

        $this->get("/ops/cases/{$order->uuid}?tab=applicant")->assertSee('***-**-4321')->assertSee('404-555-1234')->assertDontSee('••••4321');
        $this->postJson("/ops/cases/{$order->uuid}/reveal-id")->assertJson(['value' => '987-65-4321']);

        // Saved again with no country: stored as an SSN from now on.
        $order->applicant->fresh()->update(['national_id' => '111 22 3333']);
        $fresh = $order->applicant->fresh();
        $this->assertSame('111-22-3333', $fresh->national_id);
        $this->assertSame('ssn', $fresh->national_id_type);

        // A non-US national ID is left as typed.
        $fresh->update(['id_country' => 'IN', 'national_id' => 'AB1234567']);
        $this->assertSame('AB1234567', $fresh->fresh()->national_id);
        $this->assertSame('••••4567', $fresh->fresh()->maskedNationalId());
    }

    public function test_notes_stay_internal_and_messages_reach_the_client_as_data_at_ease(): void
    {
        SystemSetting::put('client_messages', true);
        $order = $this->requestedCase();
        $this->post("/ops/cases/{$order->uuid}/notes", ['body' => 'Internal: call the county clerk']);
        $this->post("/ops/cases/{$order->uuid}/messages", ['body' => 'Please confirm the second employer phone.']);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->client, 'client')->get("/portal/orders/{$order->uuid}")
            ->assertSee('Please confirm the second employer phone.')->assertDontSee('Internal: call the county clerk')->assertDontSee($this->staff->name);
    }

    public function test_the_author_can_edit_an_internal_note_but_not_delete_it(): void
    {
        $order = $this->requestedCase();
        $this->post("/ops/cases/{$order->uuid}/notes", ['body' => 'Called the cuonty clerk']);
        $note = $order->notes()->first();
        $this->get("/ops/cases/{$order->uuid}?tab=notes")->assertSee('Called the cuonty clerk')->assertSee('data-note-edit=', false)->assertDontSee('>Edited<', false);

        $this->put("/ops/cases/{$order->uuid}/notes/{$note->id}", ['body' => ''])->assertSessionHasErrors('body', null, 'note'.$note->id);
        $this->put("/ops/cases/{$order->uuid}/notes/{$note->id}", ['body' => 'Called the county clerk'])->assertRedirect();
        $this->assertSame('Called the county clerk', $note->fresh()->body);
        $this->assertNotNull($note->fresh()->edited_at);
        $this->get("/ops/cases/{$order->uuid}?tab=notes")->assertSee('Called the county clerk')->assertSee('>Edited<', false);
        // The earlier text stays in the audit history.
        $this->assertDatabaseHas('audit_logs', ['event' => 'updated', 'auditable_type' => $note->getMorphClass(), 'auditable_id' => $note->id]);

        // Someone else cannot edit it, and sees no Edit button; there is no delete route.
        $other = $this->signInStaff('Operations');
        $this->get("/ops/cases/{$order->uuid}?tab=notes")->assertSee('Called the county clerk')->assertDontSee('data-note-edit=', false);
        $this->put("/ops/cases/{$order->uuid}/notes/{$note->id}", ['body' => 'Changed by someone else'])->assertForbidden();
        $this->delete("/ops/cases/{$order->uuid}/notes/{$note->id}")->assertStatus(405);
        $this->assertSame('Called the county clerk', $note->fresh()->body);
    }

    public function test_attempts_fees_and_attribution_stay_internal(): void
    {
        $order = $this->requestedCase();
        $emp = $this->search($order, 3);
        $entry = $order->entries()->first();
        $this->post("/ops/cases/{$order->uuid}/searches/{$emp->id}/attempts", ['applicant_entry_id' => $entry->id, 'method' => 'phone', 'outcome' => 'left_message', 'contact' => 'HR 404-555-0100']);
        $this->put("/ops/cases/{$order->uuid}/searches/{$emp->id}/fee", ['third_party_fee' => '12.50', 'third_party_note' => 'The Work Number']);

        $this->assertSame('12.50', $emp->fresh()->third_party_fee);
        $this->get("/ops/cases/{$order->uuid}/searches/{$emp->id}")->assertSee('Left message')->assertSee($this->staff->name);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->client, 'client')->get("/portal/orders/{$order->uuid}")->assertDontSee('Left message')->assertDontSee('12.50')->assertDontSee('The Work Number');
    }

    public function test_client_downloads_reports_once_completed_and_uploaded_pdf_wins(): void
    {
        $order = $this->requestedCase([5]);
        $this->post("/ops/cases/{$order->uuid}/ongoing");
        $oig = $this->search($order, 5);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->client, 'client')->get("/portal/orders/{$order->uuid}/report")->assertNotFound();
        $this->actingAs($this->client, 'client')->get("/portal/orders/{$order->uuid}/searches/{$oig->id}/report")->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->staff, 'staff');
        $this->post("/ops/cases/{$order->uuid}/searches/{$oig->id}/results", ['save' => 'complete', 'fields' => ['record_found' => 'no', 'details' => 'No match']]);

        $this->app['auth']->forgetGuards();
        $page = $this->actingAs($this->client, 'client')->get("/portal/orders/{$order->uuid}");
        $page->assertSee('Clear')->assertSee('No match')->assertSee('Full Report (PDF)')->assertDontSee($this->staff->name);
        $auto = $this->actingAs($this->client, 'client')->get("/portal/orders/{$order->uuid}/report")->assertOk();
        $this->assertStringStartsWith('%PDF', $auto->getContent());

        // Super Admin uploads a replacement: the client now gets that file.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->staff, 'staff')->post("/ops/cases/{$order->uuid}/report-upload", ['file' => UploadedFile::fake()->createWithContent('final.pdf', '%PDF-1.4 uploaded version')])->assertSessionHas('status');
        $this->app['auth']->forgetGuards();
        $uploaded = $this->actingAs($this->client, 'client')->get("/portal/orders/{$order->uuid}/report")->assertOk();
        $this->assertStringContainsString('uploaded version', $uploaded->streamedContent());
        $this->assertDatabaseHas('audit_logs', ['event' => 'report_downloaded', 'actor_type' => 'client']);

        // The uploaded file went missing on the server (e.g. an update replaced the storage folder):
        // the client gets the automatic report instead of a server error.
        $upload = $order->reportUploads()->first();
        Storage::disk($upload->disk)->delete($upload->path);
        $fallback = $this->actingAs($this->client, 'client')->get("/portal/orders/{$order->uuid}/report")->assertOk();
        $this->assertStringStartsWith('%PDF', $fallback->getContent());

        // Another client can never download it.
        $intruder = ClientUser::factory()->create();
        $intruder->assignRole('Client Administrator');
        $this->actingAs($intruder, 'client')->get("/portal/orders/{$order->uuid}/report")->assertNotFound();
    }

    public function test_report_pdf_content_is_masked_and_has_no_staff_names(): void
    {
        $order = $this->requestedCase([5]);
        $this->post("/ops/cases/{$order->uuid}/ongoing");
        $oig = $this->search($order, 5);
        $this->post("/ops/cases/{$order->uuid}/searches/{$oig->id}/results", ['save' => 'complete', 'fields' => ['record_found' => 'no', 'details' => 'No match']]);

        $html = view('reports.full', [
            'order' => $order->fresh(), 'searches' => $order->searches()->with(['product.resultFields', 'results.entry'])->get(),
            'title' => 'Employment Screening Report', 'rightsPages' => [], 'reports' => app(Reports::class), 'generatedAt' => now(),
        ])->render();

        $this->assertStringContainsString('***-**-6789', $html);
        $this->assertStringContainsString('XX/XX/1990', $html);
        $this->assertStringNotContainsString('123-45-6789', $html);
        $this->assertStringNotContainsString('04/12/1990', $html);
        $this->assertStringNotContainsString($this->staff->name, $html);
        $this->assertStringNotContainsString('business day', $html);
        $this->assertStringContainsString('CONFIDENTIAL', $html);
        $this->assertNotEmpty(glob(resource_path('reports/fcra-summary-of-rights-*.png')));
    }

    public function test_staff_can_complete_the_form_in_an_emergency_with_a_release(): void
    {
        $order = app(OrderPlacement::class)->place($this->client->company, $this->client, ['first_name' => 'Pat', 'last_name' => 'Lee', 'email' => 'p@example.com'], [$this->product(5)->id], null, 'applicant');
        $base = "/ops/cases/{$order->uuid}/form";

        $this->get($base)->assertRedirect("{$base}/welcome");
        $this->get("{$base}/welcome")->assertOk()->assertSee('Data At Ease staff');
        $this->post("{$base}/welcome");
        $page = $this->get("{$base}/personal_details")->assertOk()->assertDontSee('Other Names Used')->assertDontSee('Country of Issue')->getContent();
        $this->assertMatchesRegularExpression('#Social Security Number \(SSN\)<span class="req"#', $page);
        $this->post("{$base}/personal_details", ['first_name' => 'Pat', 'last_name' => 'Lee', 'date_of_birth' => '01/02/1985', 'phone' => '404-555-0101', 'email' => 'p@example.com'])
            ->assertSessionHasErrors(['national_id' => 'Enter the Social Security number (SSN).']);
        $this->post("{$base}/personal_details", ['first_name' => 'Pat', 'last_name' => 'Lee', 'date_of_birth' => '01/02/1985', 'phone' => '404-555-0101', 'email' => 'p@example.com', 'id_country' => 'US', 'national_id' => '987654321']);
        $this->post("{$base}/current_address", ['line1' => '1 Main St', 'postal_code' => '30303', 'country_code' => 'US', 'city' => 'Atlanta', 'state' => 'GA']);
        $this->post("{$base}/fcra_disclosure", ['acknowledge' => 1])->assertRedirect("{$base}/signed_release");
        $this->post("{$base}/signed_release/documents", ['category' => 'signed_release', 'file' => UploadedFile::fake()->create('release.pdf', 50, 'application/pdf')]);
        $this->post("{$base}/signed_release", ['confirm' => 1]);
        $this->post("{$base}/state_notices", ['acknowledge' => 1]);
        // Uploads sent by the page get a JSON reply (the page retries once if the connection drops).
        Storage::fake('local');
        $this->postJson("{$base}/documents/documents", ['category' => 'supporting', 'file' => UploadedFile::fake()->image('id.jpg')])
            ->assertOk()->assertJson(['redirect' => url("{$base}/documents")]);
        $this->postJson("{$base}/documents/documents", ['category' => 'supporting', 'file' => UploadedFile::fake()->create('notes.txt', 1)])
            ->assertStatus(422)->assertJsonValidationErrors(['file' => 'Upload a photo (JPG, PNG, HEIC, WEBP) or a PDF.']);
        $this->post("{$base}/documents");
        $this->post("/ops/cases/{$order->uuid}/submit", ['attest' => 1])->assertRedirect("/ops/cases/{$order->uuid}");

        $this->assertSame('requested', $order->fresh()->status);
        $this->assertSame('staff', $order->fresh()->fill_mode);
    }

    public function test_dashboard_search_and_permissions(): void
    {
        $order = $this->requestedCase();
        $this->get('/ops')->assertOk()->assertDontSee('Overdue')->assertSee('Recent Activity');
        $this->get('/ops/cases')->assertOk()->assertDontSee('Due Soon')->assertDontSee('Overdue')->assertDontSee('Business days are counted');
        $this->get('/ops/cases?queue=overdue')->assertOk(); // an old link falls back to Requested
        $this->get("/ops/cases/{$order->uuid}")->assertSee('Report Assigned To')->assertDontSee('No target set');
        $this->get('/ops/search?q=Rivera')->assertOk()->assertSee($order->reference);
        $this->get('/ops/search?q=6789')->assertSee($order->reference);

        $readOnly = $this->signInStaff('Read-only');
        $this->get("/ops/cases/{$order->uuid}")->assertOk();
        $this->post("/ops/cases/{$order->uuid}/ongoing")->assertForbidden();
        $oig = $this->search($order, 5);
        $this->post("/ops/cases/{$order->uuid}/searches/{$oig->id}/results", ['save' => 'ongoing', 'fields' => []])->assertForbidden();

        $billing = $this->signInStaff('Billing');
        $this->post("/ops/cases/{$order->uuid}/reveal-id")->assertOk(); // cases.view, and it is logged
    }

    public function test_old_verification_answers_are_realigned_with_their_outcome(): void
    {
        $order = $this->requestedCase([3]);
        $this->post("/ops/cases/{$order->uuid}/ongoing");
        $emp = $this->search($order, 3);
        [$acme, $globex] = $order->entries()->orderBy('id')->get()->all();
        // Saved under the old fields and meaning ("Discrepancy found: No").
        foreach ([[$acme, 'Verified'], [$globex, 'Unable to verify']] as [$entry, $outcome]) {
            $emp->results()->create(['applicant_entry_id' => $entry->id, 'data' => ['outcome' => $outcome, 'discrepancy' => 'no'], 'labels' => ['outcome' => 'Outcome', 'discrepancy' => 'Discrepancy Found'],
                'record_found' => false, 'state' => 'final', 'finalised_at' => now(), 'entered_by' => $this->staff->id]);
        }
        $emp->update(['record_found' => false]);
        $this->assertFalse($emp->fresh()->record_found);
        $this->assertSame(['label' => 'Verified · Unable to verify', 'flag' => true, 'clear' => false], app(Reports::class)->outcome($emp->fresh()->load('results', 'product.resultFields')));

        (require database_path('migrations/2026_12_27_000200_align_verification_record_answers.php'))->up();

        $results = $emp->results()->orderBy('applicant_entry_id')->get();
        $this->assertSame(['yes', 'no'], $results->map(fn ($r) => $r->data['discrepancy'])->all());
        $this->assertSame([true, false], $results->pluck('record_found')->all());
        $this->assertTrue($emp->fresh()->record_found);
    }

    public function test_staff_choose_per_file_whether_the_client_sees_it(): void
    {
        $order = $this->requestedCase();
        $url = "/ops/cases/{$order->uuid}";
        $this->post("{$url}/documents", ['share' => 'internal', 'files' => [UploadedFile::fake()->create('internal-notes.pdf', 20, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->post("{$url}/documents", ['share' => 'client', 'files' => [UploadedFile::fake()->create('court-record.pdf', 20, 'application/pdf')]])->assertSessionHasNoErrors();
        $internal = $order->documents()->where('original_name', 'internal-notes.pdf')->firstOrFail();
        $shared = $order->documents()->where('original_name', 'court-record.pdf')->firstOrFail();
        $this->get($url.'?tab=documents')->assertOk()->assertSee('name="client_visible"', false)->assertSee('data-auto-submit', false);

        $portal = fn () => $this->actingAs($this->client, 'client')->get("/portal/orders/{$order->uuid}");
        $portal()->assertSee("documents/{$shared->uuid}", false)->assertDontSee("documents/{$internal->uuid}", false);

        // Swap them: show the internal file, hide the shared one.
        $this->actingAs($this->staff, 'staff')->put("{$url}/documents/{$internal->uuid}/visibility", ['client_visible' => '1'])
            ->assertRedirect()->assertSessionHas('status', '“internal-notes.pdf” is now visible to the client.');
        $this->put("{$url}/documents/{$shared->uuid}/visibility", ['client_visible' => '0'])->assertSessionHas('status', '“court-record.pdf” is now hidden from the client.');
        $portal()->assertSee("documents/{$internal->uuid}", false)->assertDontSee("documents/{$shared->uuid}", false);
        $this->get("/portal/orders/{$order->uuid}/documents/{$shared->uuid}")->assertNotFound();
        $this->get("/portal/orders/{$order->uuid}/documents/{$internal->uuid}")->assertOk();
        $this->assertTrue(AuditLog::where('auditable_id', $shared->id)->where('event', 'updated')->exists(), 'The change is in the audit history.');

        // Only staff who manage cases may change it.
        $this->signInStaff(Role::where('guard_name', 'staff')->whereDoesntHave('permissions', fn ($q) => $q->where('name', 'cases.manage'))->whereHas('permissions', fn ($q) => $q->where('name', 'cases.view'))->value('name'));
        $this->put("{$url}/documents/{$shared->uuid}/visibility", ['client_visible' => '1'])->assertForbidden();
    }

    public function test_documents_can_be_previewed_on_screen_or_downloaded(): void
    {
        $order = $this->requestedCase();
        $pdf = Document::storeContents($order, '%PDF-1.4 test', 'record.pdf', 'application/pdf', 'shared_by_staff', $this->staff);
        $word = Document::storeContents($order, 'docx', 'notes.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'shared_by_staff', $this->staff);
        $url = "/ops/cases/{$order->uuid}/documents";

        $this->get("/ops/cases/{$order->uuid}?tab=documents")->assertSee('data-preview="pdf"', false)->assertSee('data-preview="file"', false);
        $inline = $this->get("{$url}/{$pdf->uuid}?inline=1")->assertOk();
        $this->assertStringStartsWith('inline', $inline->headers->get('Content-Disposition'));
        $this->assertStringContainsString("frame-ancestors 'self'", $inline->headers->get('Content-Security-Policy'));
        $this->assertSame('SAMEORIGIN', $inline->headers->get('X-Frame-Options'));
        $this->assertStringStartsWith('attachment', $this->get("{$url}/{$pdf->uuid}")->headers->get('Content-Disposition'));
        // Files that cannot be shown are always downloaded.
        $this->assertStringStartsWith('attachment', $this->get("{$url}/{$word->uuid}?inline=1")->headers->get('Content-Disposition'));

        // The client sees the same viewer for files shared with them.
        $this->actingAs($this->client, 'client')->get("/portal/orders/{$order->uuid}")->assertSee('data-preview="pdf"', false);
        $this->assertStringStartsWith('inline', $this->get("/portal/orders/{$order->uuid}/documents/{$pdf->uuid}?inline=1")->headers->get('Content-Disposition'));
    }

    public function test_work_queue_shows_order_id_and_finds_a_persons_cases_and_searches(): void
    {
        $byCase = $this->requestedCase();
        $bySearch = $this->requestedCase([5]);
        $other = $this->requestedCase([5]);
        $megha = StaffUser::factory()->create(['name' => 'Megha Shah']);
        $megha->assignRole('Operations');
        $byCase->update(['assigned_to' => $megha->id]);
        $bySearch->searches()->first()->update(['assigned_to' => $megha->id]);

        $page = $this->get('/ops/cases?queue=all')->assertOk()->assertSee('<th>Order ID</th>', false)->assertSee('Report Assigned')->assertSee('Search Assigned');
        $page->assertSee('data-assigned="search">Megha Shah</span>', false);

        // "Anyone" set to a person: their cases and the cases where any search is theirs.
        $this->get("/ops/cases?queue=all&assignee={$megha->id}")->assertSee($byCase->reference)->assertSee($bySearch->reference)->assertDontSee($other->reference);
    }

    public function test_possibly_screened_before_matches_ssn_or_name_and_date_of_birth_for_staff_only(): void
    {
        $place = function (string $first, string $last, ?string $ssn, ?string $dob, $company = null) {
            $order = app(OrderPlacement::class)->place($company ?? $this->client->company, $this->client,
                ['first_name' => $first, 'last_name' => $last, 'email' => strtolower($first).'@example.com'], [$this->product(5)->id], null, 'applicant');
            $order->applicant->update(array_filter(['national_id' => $ssn, 'id_country' => $ssn ? 'US' : null, 'date_of_birth' => $dob]));

            return $order->fresh();
        };
        $other = Company::factory()->create(['name' => 'Other Client LLC']);
        $sameSsn = $place('Jamie', 'Smith', '123-45-6789', null, $other);                // name changed, same SSN
        $sameDob = $place('Jamie', 'Rivera', null, '1990-04-12');                       // no SSN given, same name and birthday
        $place('Jamie', 'Rivera', '999-99-6789', '1985-01-01');                          // same last four, but a different person
        $place('Alex', 'Stone', null, '1990-04-12');                                     // same birthday only
        $old = $place('Jamie', 'Rivera', '555-55-1111', null);
        $old->applicant->forceFill(['created_at' => now()->subYears(2)])->saveQuietly(); // irrelevant: different SSN

        $case = $this->requestedCase(); // Jamie Rivera, 123-45-6789, 1990-04-12
        $page = $this->get("/ops/cases/{$case->uuid}")->assertOk()->assertSee('Possibly screened before');
        $page->assertSee($sameSsn->reference)->assertSee('Same SSN; Other Client LLC', false)
            ->assertSee($sameDob->reference)->assertSee('Same name and date of birth');
        $matches = $page->viewData('duplicates');
        $this->assertCount(2, $matches);
        $this->assertEqualsCanonicalizing([$sameSsn->id, $sameDob->id], $matches->map(fn ($m) => $m['applicant']->order->id)->all());

        // Never in the Client Portal, and the SSN itself is never printed.
        $page->assertDontSee('123-45-6789');
        $this->actingAs($this->client, 'client')->get("/portal/orders/{$case->uuid}")->assertOk()->assertDontSee('Possibly screened')->assertDontSee($sameSsn->reference);
    }

    public function test_without_edit_completed_findings_drafts_stay_editable_but_completed_findings_are_locked(): void
    {
        Role::findByName('Operations', 'staff')->revokePermissionTo('results.edit');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $ops = $this->signInStaff('Operations');
        $this->assertFalse($ops->fresh()->can('results.edit'));

        $order = $this->requestedCase([5]);
        $this->post("/ops/cases/{$order->uuid}/ongoing");
        $oig = $this->search($order, 5);
        $url = "/ops/cases/{$order->uuid}/searches/{$oig->id}";

        // A draft (saved, not completed) can be changed again and again.
        $this->post("$url/results", ['save' => 'ongoing', 'fields' => ['record_found' => 'yes']])->assertRedirect();
        $this->get($url)->assertOk()->assertDontSee('is-locked');
        $this->post("$url/results", ['save' => 'complete', 'fields' => ['record_found' => 'no'], 'reason' => 'Checked again'])->assertRedirect();
        $this->assertTrue($oig->fresh()->isCompleted());

        // Once completed: locked, grayed out, and the server refuses a change.
        $this->get($url)->assertOk()->assertDontSee('Completed Findings Are Locked')->assertSee('is-locked')
            ->assertDontSee('Reason for Changing Completed Findings')->assertDontSee('Save &amp; Complete', false);
        $this->post("$url/results", ['save' => 'ongoing', 'fields' => ['record_found' => 'yes'], 'reason' => 'Trying to change it'])->assertForbidden();
        $this->assertSame('no', $oig->fresh()->results->first()->data['record_found']);

        // With the permission back, the change is allowed (with a reason).
        Role::findByName('Operations', 'staff')->givePermissionTo('results.edit');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->get($url)->assertOk()->assertDontSee('is-locked')->assertSee('Reason for Changing Completed Findings');
    }

    public function test_changing_saved_draft_findings_needs_a_reason_that_only_staff_see(): void
    {
        $order = $this->requestedCase([5]);
        $search = $this->search($order, 5);
        $url = "/ops/cases/{$order->uuid}/searches/{$search->id}";

        // First save: no reason needed; the form then asks for one.
        $this->post("$url/results", ['save' => 'ongoing', 'fields' => ['record_found' => 'no']])->assertRedirect();
        $this->get($url)->assertSee('Reason for Changing Findings');

        // Saving the same findings again, or filling in an empty field, needs no reason.
        $this->post("$url/results", ['save' => 'ongoing', 'fields' => ['record_found' => 'no ']])->assertSessionHasNoErrors();

        // A change without a reason is refused; with one it is saved and logged for staff.
        $this->post("$url/results", ['save' => 'ongoing', 'fields' => ['record_found' => 'yes']])->assertSessionHasErrors('reason');
        $this->assertSame('no', $search->fresh()->results->first()->data['record_found']);
        $this->post("$url/results", ['save' => 'ongoing', 'fields' => ['record_found' => 'yes'], 'reason' => 'Court called back'])->assertSessionHasNoErrors();
        $this->assertSame('yes', $search->fresh()->results->first()->data['record_found']);
        $this->assertTrue($search->activity()->where('action', 'edited')->where('note', 'Court called back')->exists());
        $this->assertTrue(AuditLog::where('reason', 'Court called back')->exists());
        $this->get($url)->assertSee('Court called back');

        // The client never sees the edit reason.
        $this->actingAs($this->client, 'client');
        $this->get('/portal/orders/'.$order->uuid)->assertOk()->assertDontSee('Court called back');
    }
}
