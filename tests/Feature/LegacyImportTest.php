<?php

namespace Tests\Feature;

use App\Models\Applicant;
use App\Models\ApplicantConsent;
use App\Models\ApplicantEntry;
use App\Models\ClientUser;
use App\Models\Company;
use App\Models\Document;
use App\Models\LegacyImport;
use App\Models\Order;
use App\Models\OrderMessage;
use App\Models\SearchResult;
use App\Notifications\AccountInvitation;
use App\Services\Billing;
use App\Services\CaseProcessing;
use App\Services\Legacy\LegacyImporter;
use App\Services\Legacy\LegacySource;
use Database\Seeders\ConsentDocumentSeeder;
use Database\Seeders\DefaultFormTemplateSeeder;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\LegacyFixture;
use Tests\TestCase;

class LegacyImportTest extends TestCase
{
    private string $files;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ConsentDocumentSeeder::class, ProductCatalogSeeder::class, DefaultFormTemplateSeeder::class]);
        Notification::fake();
        Storage::fake('local');
        config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
        DB::purge('legacy');
        $this->files = sys_get_temp_dir().'/dae-legacy-'.uniqid();
        LegacyFixture::build('legacy', $this->files);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->files.'/*') ?: []);
        @rmdir($this->files);
        parent::tearDown();
    }

    private function import(array $options = []): LegacyImport
    {
        return (new LegacyImporter(new LegacySource))->run($options + ['files' => $this->files, 'skip_companies' => [11]]);
    }

    private function problems(LegacyImport $run): string
    {
        return collect($run->problems)->pluck('message')->implode("\n");
    }

    public function test_a_test_run_reports_but_keeps_nothing(): void
    {
        $run = $this->import(['dry_run' => true]);

        $this->assertSame('finished', $run->status, (string) $run->error);
        $this->assertTrue($run->isDryRun());
        $this->assertSame(2, $run->counts['clients']['imported']);
        $this->assertSame(5, $run->counts['orders']['imported']);
        $this->assertSame(0, Company::whereNotNull('legacy_id')->count());
        $this->assertSame(0, Order::count());
        $this->assertSame(0, DB::table('legacy_import_map')->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertDatabaseHas('audit_logs', ['event' => 'legacy_test_run']);
    }

    public function test_import_carries_over_clients_users_orders_findings_and_documents(): void
    {
        $run = $this->import();
        $this->assertSame('finished', $run->status, (string) $run->error);
        $problems = $this->problems($run);

        // Clients, packages and users.
        $client = Company::where('legacy_id', 2)->firstOrFail();
        $this->assertSame('hr@integrated.test', $client->email);
        $this->assertSame(['Healthcare pack'], $client->bundles()->pluck('name')->all());
        $this->assertNull(Company::where('legacy_id', 11)->first());
        $admin = ClientUser::where('email', 'irene@integrated.test')->firstOrFail();
        $this->assertTrue($admin->hasRole('Client Administrator'));
        $this->assertNotNull($admin->imported_at);
        $this->assertFalse(password_verify('old-password', $admin->password));
        $this->assertTrue(ClientUser::where('email', 'ian@integrated.test')->firstOrFail()->hasRole('Client Manager'));
        $this->assertStringContainsString('No valid email address', $problems);

        // A completed case: SSN encrypted, status and dates, findings (latest row wins), signature and copy request.
        $jamie = Order::where('reference', 'DAE-OLD-101')->with('searches.product', 'applicant')->firstOrFail();
        $this->assertSame('completed', $jamie->status);
        $this->assertSame(101, $jamie->legacy_id);
        $this->assertSame('2025-03-06 15:00', $jamie->completed_at->format('Y-m-d H:i'));
        $this->assertSame('123-45-6789', $jamie->applicant->national_id);
        $this->assertNotSame('123456789', DB::table('applicants')->where('id', $jamie->applicant_id)->value('national_id'));
        $this->assertSame('1990-04-12', $jamie->applicant->date_of_birth);
        $this->assertNull($jamie->bundle_id, 'A cluster is never assumed from matching searches.');
        $this->assertSame(['migrated'], $jamie->searches->pluck('billing_status')->unique()->values()->all());
        $this->assertSame(['invited', 'requested', 'ongoing', 'completed'], DB::table('order_status_history')->where('order_id', $jamie->id)->orderBy('id')->pluck('to')->all());

        $oig = $jamie->searches->firstWhere('product.legacy_id', 5)->results()->first();
        $this->assertSame(['record_found' => 'no', 'details' => 'NO RECORD FOUND', 'comment' => 'Searched LEIE'], $oig->data);
        $this->assertTrue($jamie->searches->firstWhere('product.legacy_id', 6)->fresh()->record_found);
        $this->assertSame('final', $oig->state);
        $this->assertStringContainsString('"maybe" is not YES or NO', $problems);
        $this->assertStringContainsString('product 63, which was not ordered', $problems); // MEDL rows written as product 5 are put right

        $consent = ApplicantConsent::where('order_id', $jamie->id)->firstOrFail();
        $this->assertSame('Jamie L Rivera', $consent->typed_name);
        $this->assertTrue($consent->copy_requested);
        $this->assertSame('203.0.113.9', $consent->ip_address);
        $this->assertNotNull($consent->signature_document_id);

        $docs = Document::where('owner_type', 'order')->where('owner_id', $jamie->id)->get()->keyBy('category');
        $this->assertSame(['signature', 'applicant_id', 'report_upload'], $docs->keys()->all());
        $this->assertSame('id_101.jpg', $docs['applicant_id']->original_name);
        Storage::disk('local')->assertExists($docs['report_upload']->path);
        $this->assertStringContainsString('"evil.php" is not an allowed document type', $problems);
        $this->assertStringContainsString('"missing.png" is missing', $problems);

        $this->assertSame('Please rush this one.', OrderMessage::where('order_id', $jamie->id)->value('body'));

        // An ongoing case: per-entry verification linked to its employer entry, third-party fee, bad birth date.
        $priya = Order::where('reference', 'DAE-OLD-102')->with('searches.product', 'applicant')->firstOrFail();
        $this->assertSame('ongoing', $priya->status);
        $this->assertNull($priya->applicant->date_of_birth);
        $this->assertStringContainsString('"1970-01-01" is not a real date', $problems);
        $employer = ApplicantEntry::where('order_id', $priya->id)->where('section_key', 'employment')->firstOrFail();
        $this->assertSame(['employer' => 'Acme Corp', 'position' => 'Nurse', 'city' => 'Edison', 'state' => 'NJ', 'country_code' => 'US', 'start' => '2019-03', 'is_current' => '1', 'may_contact' => 'yes'],
            array_diff_key($employer->data, ['legacy_details' => 1]));
        $verification = SearchResult::where('applicant_entry_id', $employer->id)->firstOrFail();
        $this->assertSame(['was_employed' => 'yes', 'obtained_from' => 'HR Manager (Jane Doe)', 'end' => 'present', 'position' => 'Nurse', 'method' => 'Phone', 'comment' => 'Confirmed by HR'],
            array_intersect_key($verification->data, array_flip(['was_employed', 'obtained_from', 'end', 'position', 'method', 'comment'])));
        $this->assertTrue($verification->record_found);
        $this->assertSame('draft', $verification->state); // employment search still ongoing
        $county = $priya->searches->firstWhere('product.legacy_id', 18);
        $this->assertSame('12.50', $county->third_party_fee);
        $this->assertSame('completed', $county->status);
        $this->assertSame('unbilled', $priya->searches->firstWhere('product.legacy_id', 3)->billing_status);
        $this->assertTrue(ApplicantEntry::where('order_id', $priya->id)->where('section_key', 'address_history')->exists());

        // Requests the applicant never started; unknown product.
        $this->assertSame('cancelled', Order::where('reference', 'DAE-OLD-P3')->value('status'));
        $this->assertSame('invited', Order::where('reference', 'DAE-OLD-P4')->value('status'));
        $this->assertStringContainsString('Unknown product 4', $problems);
        $this->assertSame(1, Order::where('reference', 'DAE-OLD-106')->firstOrFail()->searches()->count());
        $this->assertNull(Order::where('reference', 'DAE-OLD-105')->first()); // client 11 left out

        // Imported work is not offered for billing again.
        $this->assertSame(0, app(Billing::class)->unbilledSearches($client)->count());
        $this->assertCount(3, $run->spot_checks);
        $this->assertTrue(collect($run->spot_checks)->firstWhere('legacy_id', '101')['ssn_matches']);
    }

    public function test_running_again_imports_nothing_twice(): void
    {
        $this->import();
        $counts = [Order::count(), Applicant::count(), SearchResult::count(), Document::count(), ClientUser::count(), OrderMessage::count()];

        $again = $this->import();
        $this->assertSame($counts, [Order::count(), Applicant::count(), SearchResult::count(), Document::count(), ClientUser::count(), OrderMessage::count()]);
        $this->assertSame(0, collect($again->counts)->sum('imported'));
        $this->assertSame(5, $again->counts['orders']['already']);
    }

    public function test_an_import_can_be_rolled_back_until_new_work_is_added(): void
    {
        $run = $this->import();
        $this->assertNull(LegacyImporter::rollbackBlocker($run));
        LegacyImporter::rollback($run);

        $this->assertSame('rolled_back', $run->fresh()->status);
        $this->assertSame(0, Order::count());
        $this->assertSame(0, Applicant::count());
        $this->assertNull(Company::where('legacy_id', 2)->first());
        $this->assertSame(0, ClientUser::count());
        $this->assertSame([], Storage::disk('local')->allFiles());

        // Import again, then do new work in the new system: rollback is blocked.
        $second = $this->import();
        $this->travel(1)->minutes();
        $staff = $this->signInStaff();
        $priya = Order::where('reference', 'DAE-OLD-102')->firstOrFail();
        app(CaseProcessing::class)->saveResult($priya->searches()->whereHas('product', fn ($q) => $q->where('legacy_id', 18))->first(), null, ['record_found' => 'yes'], true, $staff, 'Updated county result');
        $this->assertNotNull(LegacyImporter::rollbackBlocker($second));
    }

    public function test_command_runs_a_test_import(): void
    {
        $this->artisan('dae:import-legacy', ['--dry-run' => true, '--files' => $this->files, '--skip-clients' => '11'])
            ->expectsOutputToContain('finished (nothing was kept)')
            ->assertSuccessful();
        $this->assertSame(0, Order::count());
    }

    public function test_data_migration_page_runs_reports_rolls_back_and_invites(): void
    {
        $this->signInStaff();
        $this->get('/ops/migration')->assertOk()->assertSee('Connected')->assertSee('Applicants');

        // A real import needs the typed confirmation.
        $this->post('/ops/migration/run', ['mode' => 'import', 'stale_days' => 90, 'files' => $this->files])->assertSessionHasErrors('confirm');
        $this->post('/ops/migration/run', ['mode' => 'dry_run', 'stale_days' => 90, 'files' => '/no/such/folder'])->assertSessionHasErrors('files');

        $this->post('/ops/migration/run', ['mode' => 'dry_run', 'stale_days' => 90, 'files' => $this->files, 'skip_clients' => '11'])->assertRedirect();
        $dry = LegacyImport::latest('id')->firstOrFail();
        $this->get("/ops/migration/{$dry->id}")->assertOk()->assertSee('Test run')->assertSee('Spot checks')->assertSee('Unknown product 4');
        $this->assertSame(0, Order::count());

        $this->post('/ops/migration/run', ['mode' => 'import', 'confirm' => 'IMPORT', 'stale_days' => 90, 'files' => $this->files, 'skip_clients' => '11'])->assertRedirect();
        $run = LegacyImport::latest('id')->firstOrFail();
        $this->assertSame(5, Order::count());
        $csv = $this->get("/ops/migration/{$run->id}/problems")->assertOk()->streamedContent();
        $this->assertStringContainsString('evil.php', $csv);

        // Invitations to imported users who never signed in.
        $this->post('/ops/migration/invite')->assertSessionHas('status');
        Notification::assertSentTo(ClientUser::where('email', 'irene@integrated.test')->first(), AccountInvitation::class);
        Notification::assertSentTo(ClientUser::where('email', 'ian@integrated.test')->first(), AccountInvitation::class);

        $this->post("/ops/migration/{$run->id}/rollback", ['confirm' => 'yes'])->assertSessionHasErrors('confirm');
        $this->post("/ops/migration/{$run->id}/rollback", ['confirm' => 'ROLL BACK'])->assertRedirect('/ops/migration');
        $this->assertSame(0, Order::count());

        $this->signInStaff('Operations');
        $this->get('/ops/migration')->assertForbidden();
    }

    public function test_page_explains_how_to_connect_when_no_legacy_database_is_set(): void
    {
        config(['database.connections.legacy' => ['driver' => 'mysql', 'database' => '', 'host' => '127.0.0.1']]);
        DB::purge('legacy');
        $this->signInStaff();
        $this->get('/ops/migration')->assertOk()->assertSee('Not connected')->assertSee('LEGACY_DB_DATABASE');
        $this->assertSame('failed', $this->import()->status);
    }
}
