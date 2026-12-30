<?php

namespace Tests\Feature;

use App\Http\Controllers\Portal\OrderController;
use App\Mail\VerificationRequest;
use App\Models\AuditLog;
use App\Models\ClientUser;
use App\Models\DocumentRequest;
use App\Models\Order;
use App\Models\Product;
use App\Models\StaffUser;
use App\Models\VerificationTemplate;
use App\Notifications\DocumentRequestEmail;
use App\Notifications\PlatformNotification;
use App\Services\CaseProcessing;
use App\Services\OrderPlacement;
use App\Services\Reports;
use App\Support\ReportHtml;
use Database\Seeders\ConsentDocumentSeeder;
use Database\Seeders\DefaultFormTemplateSeeder;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CandidateEmailTest extends TestCase
{
    private ClientUser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ConsentDocumentSeeder::class, ProductCatalogSeeder::class, DefaultFormTemplateSeeder::class]);
        Notification::fake();
        $this->client = ClientUser::factory()->create();
        $this->client->assignRole('Client Administrator');
        $this->signInStaff();
    }

    private function placeCase(array $legacy): Order
    {
        $order = app(OrderPlacement::class)->place($this->client->company, $this->client, ['first_name' => 'Jamie', 'last_name' => 'Rivera', 'email' => 'jamie@example.com'],
            Product::whereIn('legacy_id', $legacy)->pluck('id')->all(), null, 'applicant');
        $order->forceFill(['requested_at' => now(), 'submitted_at' => now()])->save();
        $order->transitionTo('requested');
        app(CaseProcessing::class)->moveToOngoing($order->fresh(), auth('staff')->user());

        return $order->fresh();
    }

    public function test_staff_send_a_template_to_the_candidate_and_it_is_counted_in_the_history(): void
    {
        Mail::fake();
        $order = $this->placeCase([18]);
        $template = VerificationTemplate::where('section', 'candidate')->firstOrFail();

        $page = $this->get("/ops/cases/{$order->uuid}?tab=email")->assertOk()->assertSee('Email Candidate')->assertSee($template->name);
        $draft = $page->viewData('emailDraft');
        $this->assertStringContainsString('Hello '.$order->applicant->first_name, $draft['body']);
        $this->assertStringContainsString($order->reference, $draft['subject']);

        // A placeholder that was not filled in stops the send.
        $this->post("/ops/cases/{$order->uuid}/email", ['template_id' => $template->id, 'to' => 'a@example.com', 'subject' => 'Hi', 'body' => 'Your {employer}'])
            ->assertSessionHasErrors('body');
        Mail::assertNothingSent();

        foreach ([1, 2] as $i) {
            $this->post("/ops/cases/{$order->uuid}/email", ['template_id' => $template->id, 'to' => $order->applicant->email, 'subject' => $draft['subject'], 'body' => $draft['body']."\nMore {$i}"])
                ->assertSessionHasNoErrors()->assertSessionHas('status');
        }
        Mail::assertSent(VerificationRequest::class, 2);
        $this->assertSame(2, AuditLog::where('order_id', $order->id)->where('event', 'candidate_email_sent')->count());

        $this->get("/ops/cases/{$order->uuid}?tab=email")->assertSee('Email sent x2');
        $this->get("/ops/cases/{$order->uuid}?tab=history")->assertSee('Email sent to the candidate x2');
    }

    public function test_email_templates_page_replaces_verification_emails(): void
    {
        $this->get('/ops/verification-templates')->assertOk()->assertSee('Candidate Templates')->assertSee('Reporting Templates')->assertDontSee('Verification Emails')->assertSee('Email to the Candidate');
        $this->get('/ops')->assertSee('Searches')->assertDontSee('Result Wording');
        $this->post('/ops/verification-templates', ['name' => 'status update', 'section' => 'candidate', 'subject' => 'Update', 'body' => 'Hello {first_name}', 'is_active' => 1])->assertSessionHas('status');
        $this->assertDatabaseHas('verification_templates', ['name' => 'Status Update', 'section' => 'candidate']);
    }

    public function test_history_counts_repeated_events(): void
    {
        $order = $this->placeCase([18]);
        $search = $order->searches()->first();
        foreach ([1, 2] as $i) {
            $search->activity()->create(['staff_user_id' => auth('staff')->id(), 'action' => 'completed']);
        }
        $titles = OrderController::timeline($order->fresh())->pluck('title')->all();
        $this->assertContains('Search completed x2', $titles);
        $this->assertContains('Search completed', $titles);
        $this->get("/ops/cases/{$order->uuid}/searches/{$search->id}")->assertSee('Completed x2');
    }

    public function test_report_header_shows_package_and_ssn_only(): void
    {
        $order = $this->placeCase([18]);
        $order->update(['client_reference' => 'REF-77']);
        $order->applicant->update(['other_names' => 'J. R.', 'national_id_type' => 'other', 'national_id' => 'X1234567']);
        $html = view('reports.search', ['order' => $order->fresh(), 'searches' => $order->searches()->with('product.resultFields', 'results')->get(), 'reports' => app(Reports::class), 'title' => 'Report'])->render();
        $this->assertStringContainsString('>SSN<', $html);
        foreach (['Other Names', 'Client Reference', 'REF-77', 'ID number', 'Package'] as $gone) {
            $this->assertStringNotContainsString($gone, $html);
        }
    }

    public function test_staff_get_a_bell_notification_when_a_client_changes_searches(): void
    {
        $order = app(OrderPlacement::class)->place($this->client->company, $this->client, ['first_name' => 'Jamie', 'last_name' => 'Rivera', 'email' => 'jamie@example.com'],
            Product::whereIn('legacy_id', [5, 18])->pluck('id')->all(), null, 'applicant');
        $order->forceFill(['requested_at' => now(), 'submitted_at' => now()])->save();
        $order->transitionTo('requested');
        $staff = auth('staff')->user();

        $this->actingAs($this->client, 'client');
        $this->post("/portal/orders/{$order->uuid}/searches", ['products' => [Product::where('legacy_id', 2)->value('id')]])->assertRedirect();
        $search = $order->searches()->whereHas('product', fn ($q) => $q->where('legacy_id', 5))->first();
        $this->delete("/portal/orders/{$order->uuid}/searches/{$search->id}")->assertRedirect();

        Notification::assertSentTo($staff, PlatformNotification::class, fn ($n, $channels) => $n->event === 'client_searches_changed' && str_contains($n->subject, 'added') && $channels === ['database']);
        Notification::assertSentTo($staff, PlatformNotification::class, fn ($n) => $n->event === 'client_searches_changed' && str_contains($n->subject, 'removed'));
    }

    public function test_searches_tab_highlights_only_flagged_results(): void
    {
        $order = $this->placeCase([5, 18]);
        foreach ($order->searches()->with('product')->get() as $search) {
            app(CaseProcessing::class)->saveResult($search, null, ['record_found' => $search->product->legacy_id == 18 ? 'yes' : 'no'], true, auth('staff')->user());
        }
        $this->get("/ops/cases/{$order->uuid}?tab=searches")->assertOk()->assertSee('Record Found')->assertDontSee('No Record Found');
    }

    public function test_dashboard_shows_orders_by_client_with_period_filters(): void
    {
        $this->placeCase([5, 18]);
        $page = $this->get('/ops')->assertOk()->assertDontSee('Average Age')->assertDontSee('Due Soon')->assertSee('Orders by Client')->assertSee('Reports Ordered Over Time');
        $row = $page->viewData('byClient')['rows']->first();
        $this->assertSame([$this->client->company->name, 1, 2], [$row['company']->name, $row['reports'], $row['searches']]);
        $this->assertSeeInOrderStatuses($page->getContent());
        foreach (['30d' => 30, 'week' => 8, 'month' => 12, 'year' => 5] as $period => $bars) {
            $this->assertCount($bars, $this->get('/ops?trend='.$period.'&clients='.$period.'&client='.$this->client->company_id)->assertOk()->viewData('trend'));
        }
    }

    private function assertSeeInOrderStatuses(string $html): void
    {
        $positions = array_map(fn ($q) => strpos($html, 'queue='.$q), ['invited', 'requested', 'ongoing', 'completed']);
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions, 'Status cards: Invited, Requested, Ongoing, Completed.');
    }

    public function test_client_downloads_a_progress_report_while_ongoing(): void
    {
        $order = $this->placeCase([5, 18]);
        $order->update(['status' => 'ongoing']);
        $criminal = $order->searches()->with('product')->get()->first(fn ($s) => $s->product->legacy_id == 18);
        app(CaseProcessing::class)->saveResult($criminal, null, ['record_found' => 'no'], true, auth('staff')->user());
        $this->get("/ops/cases/{$order->uuid}?tab=documents")->assertOk()->assertSee('Progress Report (PDF)');
        $this->get("/ops/cases/{$order->uuid}/progress-report")->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->actingAs($this->client, 'client');
        $this->get("/portal/orders/{$order->uuid}")->assertOk()->assertSee('Progress Report (PDF)');
        $this->get("/portal/orders/{$order->uuid}/progress-report")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertDatabaseHas('audit_logs', ['event' => 'report_downloaded', 'actor_type' => 'client']);

        $html = view('reports.full', ['order' => $order->fresh(), 'searches' => $order->searches()->with(['product.resultFields', 'results.entry'])->get(), 'title' => 'Employment Screening Progress Report', 'progress' => true, 'rightsPages' => [], 'reports' => app(Reports::class), 'generatedAt' => now()])->render();
        $this->assertStringContainsString('In Progress', $html);
        $this->assertStringContainsString('1 of 2 searches is completed', $html);

        $order->update(['status' => 'completed']);
        $this->get("/portal/orders/{$order->uuid}/progress-report")->assertNotFound();
    }

    public function test_staff_edit_any_text_of_a_completed_report_and_the_earlier_version_is_kept(): void
    {
        Storage::fake('local');
        $order = $this->placeCase([18]);
        $search = $order->searches()->with('product')->first();
        app(CaseProcessing::class)->saveResult($search, null, ['record_found' => 'yes', 'details' => 'One record'], true, auth('staff')->user());
        $order->refresh();
        $this->assertSame('completed', $order->status);

        $this->get("/ops/cases/{$order->uuid}")->assertSee('Edit Report');
        $this->get("/ops/cases/{$order->uuid}/report/edit")->assertOk()->assertSee('Click any text in the report')->assertSee('data-report-frame', false);
        $page = $this->get("/ops/cases/{$order->uuid}/report/edit/page")->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertSee('data-region="body"', false)
            ->assertSee('DISCLAIMER:')->assertDontSee('follow the adverse action process');
        // The framed report may use its own styles but can never run a script.
        $this->assertStringStartsWith("default-src 'none'", (string) $page->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('script-src', (string) $page->headers->get('Content-Security-Policy'));

        $regions = [
            'sub' => 'Employment Screening Services',
            'doc' => '<strong>Employment Screening Report</strong>Order ID '.$order->reference,
            'footer' => 'CONFIDENTIAL.',
            'body' => '<h2>Report Summary</h2><div class="flagbox" onclick="alert(1)" style="color:red"><strong>1 search needs review.</strong> Please call us before you decide.</div><script>alert(1)</script><img src="x"><a href="https://evil.test">link text</a>',
        ];
        $this->put("/ops/cases/{$order->uuid}/report/edit", ['regions' => $regions, 'changed' => 1])->assertSessionHasErrors('reason');
        $this->put("/ops/cases/{$order->uuid}/report/edit", ['regions' => $regions, 'changed' => 0, 'reason' => 'Nothing'])->assertSessionHas('status', 'Nothing was changed.');
        $this->put("/ops/cases/{$order->uuid}/report/edit", ['regions' => $regions, 'changed' => 1, 'reason' => 'Changed the summary wording'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame('completed', $order->status, 'The order stays Completed.');
        $reports = app(Reports::class);
        $source = $reports->editedSource($order);
        $this->assertNotNull($source);
        $this->assertStringContainsString('Please call us before you decide.', $source['body']);
        $this->assertStringContainsString('class="flagbox"', $source['body']);
        foreach (['script', 'onclick', 'style=', '<img', 'href', 'evil.test'] as $bad) {
            $this->assertStringNotContainsString($bad, $source['body']);
        }
        $this->assertStringContainsString('link text', $source['body']);

        $upload = $order->reportUploads()->first();
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($upload->path));
        $version = $order->documents()->where('category', 'report_version')->first();
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($version->path));
        $this->assertDatabaseHas('audit_logs', ['event' => 'report_edited', 'reason' => 'Changed the summary wording']);

        // The editor now opens the edited text; it can start over from the case data.
        $this->get("/ops/cases/{$order->uuid}/report/edit/page")->assertSee('Please call us before you decide.');
        $this->get("/ops/cases/{$order->uuid}/report/edit/page?from_case=1")->assertDontSee('Please call us before you decide.');
        $this->get("/ops/cases/{$order->uuid}?tab=documents")->assertSee('Edited PDF')->assertDontSee('Edited report text');

        // A second edit keeps the first edited PDF as an earlier version.
        $regions['body'] = '<p>Second version.</p>';
        $this->put("/ops/cases/{$order->uuid}/report/edit", ['regions' => $regions, 'changed' => 1, 'reason' => 'Second edit'])->assertSessionHasNoErrors();
        $this->assertSame(2, $order->documents()->where('category', 'report_version')->count());
        $this->assertSame(1, $order->reportUploads()->count());

        $source = $order->documents()->where('category', 'report_source')->first();
        $this->actingAs($this->client, 'client');
        $this->get("/portal/orders/{$order->uuid}/report")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get("/portal/orders/{$order->uuid}")->assertOk()->assertDontSee($version->original_name)->assertDontSee($source->original_name);
        $this->get("/portal/orders/{$order->uuid}/documents/{$version->uuid}")->assertNotFound();
        $this->get("/portal/orders/{$order->uuid}/documents/{$source->uuid}")->assertNotFound();
    }

    public function test_report_text_cleaner_keeps_only_document_markup(): void
    {
        $clean = ReportHtml::clean('<p class="pill pill-flag" data-x="1">Hi <b>there</b><iframe src="x"></iframe></p><td colspan="2" rowspan="abc">x</td><font color="red">kept</font><!-- note -->');
        $this->assertSame('<p class="pill pill-flag">Hi <b>there</b></p><td colspan="2">x</td>kept', $clean);
    }

    public function test_records_found_card_has_periods_and_opens_the_cases(): void
    {
        $flagged = $this->placeCase([18]);
        $clear = $this->placeCase([18]);
        $clear->applicant->update(['first_name' => 'Clearcase']);
        $staff = auth('staff')->user();
        app(CaseProcessing::class)->saveResult($flagged->searches()->first(), null, ['record_found' => 'yes', 'details' => 'One record'], true, $staff);
        app(CaseProcessing::class)->saveResult($clear->searches()->first(), null, ['record_found' => 'no'], true, $staff);

        $page = $this->get('/ops')->assertOk()->assertSee('Records Found')->assertSee('In searches completed this month');
        $this->assertSame(1, $page->viewData('recordsCount'));
        $page->assertSee(route('ops.cases.index', ['queue' => 'all', 'records' => 1, 'from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()]));

        foreach (['30d' => 'in the last 30 days', 'ytd' => 'this year', 'year' => 'in the last 12 months'] as $period => $words) {
            $this->assertSame(1, $this->get('/ops?records='.$period)->assertSee('In searches completed '.$words)->viewData('recordsCount'));
        }
        $old = now()->subYears(2)->toImmutable();
        $this->assertSame(0, $this->get('/ops?records=custom&records_from='.$old->format('m/d/Y').'&records_to='.$old->addDays(5)->format('m/d/Y'))
            ->assertSee('In searches completed '.$old->format('m/d/Y'))->viewData('recordsCount'));

        $this->get('/ops/cases?queue=all&records=1&from='.now()->startOfMonth()->toDateString().'&to='.now()->toDateString())->assertOk()
            ->assertSee('Showing cases with a record found')->assertSee($flagged->reference)->assertDontSee('Clearcase');
        $this->get('/ops/cases?queue=all&records=1&from='.$old->toDateString().'&to='.$old->toDateString())->assertOk()->assertDontSee($flagged->reference.'<');
    }

    public function test_staff_request_documents_and_the_candidate_uploads_them_through_a_secure_link(): void
    {
        Storage::fake('local');
        $order = $this->placeCase([18]);

        $page = $this->get("/ops/cases/{$order->uuid}?tab=email")->assertOk()->assertSee('Request Documents')->assertSee('Send Secure Link');
        $this->assertStringContainsString('Dear Jamie,', $page->viewData('requestDraft')['body']);

        $this->post("/ops/cases/{$order->uuid}/document-requests", ['request_to' => 'jamie@example.com', 'request_subject' => 'Documents needed',
            'request_body' => "Dear Jamie,\n\nPlease send a copy of your diploma."])->assertRedirect()->assertSessionHas('status');
        $docRequest = $order->documentRequests()->firstOrFail();
        $sent = null;
        Notification::assertSentOnDemand(DocumentRequestEmail::class, function ($n, $channels, $notifiable) use (&$sent) {
            $sent = $n;

            return $notifiable->routes['mail'] === ['jamie@example.com' => 'Jamie Rivera'];
        });
        $mail = $sent->toMail(new AnonymousNotifiable);
        $this->assertSame('Upload Documents', $mail->actionText);
        $this->assertContains('Please send a copy of your diploma.', $mail->introLines);
        $token = basename($mail->actionUrl);
        $this->assertSame(hash('sha256', $token), $docRequest->token_hash); // only the hash is stored

        // The candidate's page: no sign-in, opened once is recorded.
        $this->app['auth']->forgetGuards();
        $this->get("/upload/{$token}")->assertOk()->assertSee('Upload Documents')->assertSee($order->company->name)->assertDontSee($order->reference);
        $this->assertNotNull($docRequest->fresh()->opened_at);
        $this->get('/upload/'.str_repeat('a', 48))->assertOk()->assertSee('This Link Is Not Available');

        $this->post("/upload/{$token}", ['files' => [UploadedFile::fake()->create('notes.txt', 1)]])->assertSessionHasErrors('files.0');
        $this->post("/upload/{$token}", [])->assertSessionHasErrors(['note' => 'Attach a file or write a message.']);
        $this->post("/upload/{$token}", [
            'files' => [UploadedFile::fake()->image('diploma.jpg'), UploadedFile::fake()->create('transcript.pdf', 50, 'application/pdf')],
            'note' => 'The transcript is page 2.',
        ])->assertRedirect("/upload/{$token}")->assertSessionHas('received', ['diploma.jpg', 'transcript.pdf']);
        // A confirmation, and the link is closed: nothing more can be sent.
        $this->get("/upload/{$token}")->assertOk()->assertSee('Thank You')->assertSee('Your 2 files and your message were sent to Data At Ease.')
            ->assertSee('this link is now closed')->assertDontSee('Upload Documents');
        $this->get("/upload/{$token}")->assertSee('Your documents were sent to Data At Ease on');
        $this->post("/upload/{$token}", ['files' => [UploadedFile::fake()->image('again.jpg')]])->assertSee('This Link Is Not Available');
        $this->assertSame(2, $order->documents()->where('category', 'requested_document')->count());
        $docRequest = $docRequest->fresh();
        $this->assertSame(2, $docRequest->files_count);
        $this->assertSame('The transcript is page 2.', $docRequest->notes[0]['text']);
        $this->assertStringNotContainsString('transcript is page 2', json_encode(AuditLog::where('event', 'documents_received')->value('new_values')));

        // Staff see the files and the note; clients never see them.
        $this->actingAs(StaffUser::role('Owner', 'staff')->first(), 'staff');
        $this->get("/ops/cases/{$order->uuid}?tab=documents")->assertOk()->assertSee('diploma.jpg')->assertSee('Requested from the candidate')
            ->assertSee('Document Requests')->assertSee('2 files received with a message')->assertSee('The transcript is page 2.');
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->client, 'client')->get("/portal/orders/{$order->uuid}")->assertOk()->assertDontSee('diploma.jpg');

        $this->assertSame(2, $order->documents()->where('category', 'requested_document')->count());

        // A message alone is enough (for example a number the candidate was asked for); it is stored encrypted.
        $this->app['auth']->forgetGuards();
        [$second, $token2] = DocumentRequest::issue($order, 'jamie@example.com', StaffUser::role('Owner', 'staff')->first());
        $this->post("/upload/{$token2}", ['note' => 'My SSN is 123-45-6789.'])->assertRedirect("/upload/{$token2}");
        $this->get("/upload/{$token2}")->assertSee('Your message was sent to Data At Ease.');
        $this->assertSame(['Message received', 0], [$second->fresh()->status(), $second->fresh()->files_count]);
        $this->assertStringNotContainsString('123-45-6789', (string) DB::table('document_requests')->where('id', $second->id)->value('notes'));

        // Expired links stop working.
        [$third, $token3] = DocumentRequest::issue($order, 'jamie@example.com', StaffUser::role('Owner', 'staff')->first());
        $third->update(['expires_at' => now()->subDay()]);
        $this->get("/upload/{$token3}")->assertSee('This Link Is Not Available');
        $this->post("/upload/{$token3}", ['files' => [UploadedFile::fake()->image('late.jpg')]])->assertSee('This Link Is Not Available');
        $this->assertSame(2, $order->documents()->where('category', 'requested_document')->count());
    }

    public function test_staff_and_clients_share_files_on_an_order_and_upload_links_show_under_sent_emails(): void
    {
        Storage::fake('local');
        $order = $this->placeCase([18]);

        // Staff: shared with the client, or internal.
        $this->post("/ops/cases/{$order->uuid}/documents", ['share' => 'client', 'files' => [UploadedFile::fake()->create('court-record.pdf', 30, 'application/pdf')]])
            ->assertRedirect()->assertSessionHas('status', '1 file shared with the client.');
        $this->post("/ops/cases/{$order->uuid}/documents", ['share' => 'internal', 'files' => [UploadedFile::fake()->create('call-notes.pdf', 30, 'application/pdf')]])
            ->assertSessionHas('status', '1 file added (Data At Ease only).');
        $this->post("/ops/cases/{$order->uuid}/documents", ['share' => 'client', 'files' => [UploadedFile::fake()->create('x.exe', 1)]])->assertSessionHasErrors('files.0');

        // The client sees the shared file only, uploads their own, and Data At Ease sees it.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->client, 'client');
        $page = $this->get("/portal/orders/{$order->uuid}")->assertOk()->assertSee('court-record.pdf')->assertDontSee('call-notes.pdf')
            ->assertSee('Send Files to Data At Ease')->assertSee('Document shared by Data At Ease');
        $internal = $order->documents()->where('original_name', 'call-notes.pdf')->first();
        $this->get("/portal/orders/{$order->uuid}/documents/{$internal->uuid}")->assertNotFound();
        $this->post("/portal/orders/{$order->uuid}/documents", ['files' => [UploadedFile::fake()->image('offer-letter.jpg')]])
            ->assertRedirect()->assertSessionHas('status', 'Your file was sent to Data At Ease.');
        $this->get("/portal/orders/{$order->uuid}")->assertSee('offer-letter.jpg')->assertSee('Uploaded by the client');

        $this->app['auth']->forgetGuards();
        $this->actingAs(StaffUser::role('Owner', 'staff')->first(), 'staff');
        $this->get("/ops/cases/{$order->uuid}?tab=documents")->assertOk()->assertSee('offer-letter.jpg')->assertSee('Uploaded by the client')
            ->assertSee('call-notes.pdf')->assertSee('Internal (Data At Ease only)');

        // Request Documents is listed under Sent Emails.
        $this->post("/ops/cases/{$order->uuid}/document-requests", ['request_to' => 'jamie@example.com', 'request_subject' => 'Documents needed', 'request_body' => 'Please send your diploma.']);
        $this->get("/ops/cases/{$order->uuid}?tab=email")->assertSee('Upload link sent')->assertSee('Request Documents · To jamie@example.com');
    }
}
