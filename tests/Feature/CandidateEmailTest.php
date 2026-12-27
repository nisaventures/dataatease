<?php

namespace Tests\Feature;

use App\Http\Controllers\Portal\OrderController;
use App\Mail\VerificationRequest;
use App\Models\AuditLog;
use App\Models\ClientUser;
use App\Models\Order;
use App\Models\Product;
use App\Models\VerificationTemplate;
use App\Notifications\PlatformNotification;
use App\Services\CaseProcessing;
use App\Services\OrderPlacement;
use App\Services\Reports;
use Database\Seeders\ConsentDocumentSeeder;
use Database\Seeders\DefaultFormTemplateSeeder;
use Database\Seeders\ProductCatalogSeeder;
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
        $this->get('/ops/verification-templates')->assertOk()->assertSee('Email Templates')->assertDontSee('Verification Emails')->assertSee('Email to the Candidate');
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
        foreach (['Other Names', 'Client Reference', 'REF-77', 'ID number', 'Cluster'] as $gone) {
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

    public function test_staff_correct_a_completed_report_and_the_earlier_version_is_kept(): void
    {
        Storage::fake('local');
        $order = $this->placeCase([18]);
        $search = $order->searches()->with('product')->first();
        app(CaseProcessing::class)->saveResult($search, null, ['record_found' => 'no'], true, auth('staff')->user());
        $order->refresh();
        $this->assertSame('completed', $order->status);
        $result = $search->results()->first();
        $fields = $result->data;

        $this->get("/ops/cases/{$order->uuid}")->assertSee('Edit Report');
        $this->get("/ops/cases/{$order->uuid}/report/edit")->assertOk()->assertSee('What Was Corrected');

        $this->put("/ops/cases/{$order->uuid}/report/edit", ['applicant' => ['first_name' => 'Samar', 'last_name' => 'Desai'], 'results' => [$result->id => $fields]])->assertSessionHasErrors('reason');
        $this->put("/ops/cases/{$order->uuid}/report/edit", [
            'applicant' => ['first_name' => 'Samar', 'middle_name' => '', 'last_name' => 'Desaai', 'date_of_birth' => ''],
            'results' => [$result->id => ['record_found' => 'yes'] + $fields],
            'reason' => 'Typo in the last name',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame('completed', $order->status, 'The report stays Completed.');
        $this->assertSame('Desaai', $order->applicant->last_name);
        $this->assertSame('yes', $result->fresh()->data['record_found']);
        $this->assertTrue((bool) $search->fresh()->record_found);
        $version = $order->documents()->where('category', 'report_version')->first();
        $this->assertNotNull($version);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($version->path));
        $this->assertDatabaseHas('audit_logs', ['event' => 'report_corrected', 'reason' => 'Typo in the last name']);

        $this->actingAs($this->client, 'client');
        $this->get("/portal/orders/{$order->uuid}")->assertOk()->assertDontSee($version->original_name);
        $this->get("/portal/orders/{$order->uuid}/documents/{$version->uuid}")->assertNotFound();
    }
}
