<?php

namespace Tests\Feature;

use App\Models\ApplicantInvitation;
use App\Models\AuditLog;
use App\Models\ClientUser;
use App\Models\Company;
use App\Models\ConsentDocument;
use App\Models\ConsentDocumentVersion;
use App\Models\Document;
use App\Models\FormTemplateVersion;
use App\Models\Order;
use App\Models\Product;
use App\Models\StaffUser;
use App\Notifications\ApplicantFormInvitation;
use App\Services\OrderPlacement;
use App\Services\Reports;
use App\Support\DrawnSignature;
use Database\Seeders\ConsentDocumentSeeder;
use Database\Seeders\DefaultFormTemplateSeeder;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApplicantFormTest extends TestCase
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

    /** Place an order as the client and return [order, token]. */
    private function placeOrder(array $products, string $mode = 'applicant'): array
    {
        $this->actingAs($this->client, 'client')->post('/portal/orders', [
            'first_name' => 'Jamie', 'last_name' => 'Rivera', 'email' => 'jamie@example.com',
            'products' => $products, 'fill_mode' => $mode,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $order = Order::latest('id')->firstOrFail();
        $token = null;
        if ($mode === 'applicant') {
            Notification::assertSentOnDemand(ApplicantFormInvitation::class, function ($n, $channels, $notifiable) use (&$token) {
                $token = $n->token;
                $mail = $n->toMail($notifiable);
                $this->assertSame('Action Required: '.$n->order->company->name.': Employment Screening form for Jamie Rivera', $mail->subject);
                $this->assertSame('Dear Jamie,', $mail->greeting);
                $this->assertContains('Data At Ease is conducting your Employment Screening on behalf of '.$n->order->company->name.' as part of your application process.', $mail->introLines);
                $this->assertSame('Open My Secure Form', $mail->actionText);
                $this->assertStringContainsString('This secure link was created exclusively for you.', implode(' ', $mail->outroLines));
                $this->assertStringContainsString('assistance@dataatease.com', implode(' ', $mail->outroLines));
                $this->assertStringNotContainsStringIgnoringCase('background', implode(' ', array_merge([$mail->subject], $mail->introLines, $mail->outroLines, [$mail->salutation])));
                $this->assertStringContainsString('This email was sent by Data At Ease Employment Screening Services.', (string) $mail->render());

                return array_key_exists('jamie@example.com', $notifiable->routes['mail']);
            });
        }
        $this->app['auth']->forgetGuards();

        return [$order, $token];
    }

    private function identity(array $overrides = []): array
    {
        return $overrides + ['first_name' => 'Jamie', 'last_name' => 'Rivera', 'date_of_birth' => '1990-04-12', 'phone' => '404-555-0101',
            'email' => 'jamie@example.com', 'id_country' => 'US', 'national_id' => '123456789'];
    }

    private function address(string $state = 'GA'): array
    {
        return ['line1' => '100 Peachtree St NW', 'postal_code' => '30303', 'country_code' => 'US', 'city' => 'Atlanta', 'state' => $state];
    }

    public function test_applicant_completes_and_submits_the_form_from_the_emailed_link(): void
    {
        [$order, $token] = $this->placeOrder($this->products(3, 5));
        $this->assertSame('invited', $order->status);
        $this->assertSame(2, $order->searches()->count());

        $this->get("/apply/{$token}")->assertRedirect('/apply/form');
        $this->get('/apply/form')->assertRedirect('/apply/form/welcome');
        $this->get('/apply/form/welcome')->assertOk()->assertSee($order->company->name);

        // Cannot skip ahead.
        $this->get('/apply/form/review')->assertRedirect('/apply/form/welcome');

        $this->post('/apply/form/welcome')->assertRedirect('/apply/form/personal_details');
        $this->get('/apply/form/personal_details')->assertOk()->assertSee('id="f-first_name"', false)->assertDontSee('<x-field', false);
        // The order's details are not filled in: the applicant types their own (round 25).
        $this->get('/apply/form/personal_details')->assertOk()->assertDontSee('value="Jamie"', false)->assertDontSee('value="jamie@example.com"', false);
        $this->post('/apply/form/personal_details', $this->identity(['national_id' => '12-34']))->assertSessionHasErrors('national_id');
        $this->post('/apply/form/personal_details', $this->identity())->assertRedirect('/apply/form/current_address');
        $this->get('/apply/form/personal_details')->assertSee('value="Jamie"', false)->assertSee('On file:');
        $this->post('/apply/form/current_address', $this->address('Georgia'))->assertRedirect('/apply/form/fcra_disclosure');
        $this->assertSame('GA', $order->entries()->where('section_key', 'address')->first()->data['state'], 'State names are stored as codes.');

        $this->post('/apply/form/fcra_disclosure')->assertSessionHasErrors('acknowledge');
        $this->post('/apply/form/fcra_disclosure', ['acknowledge' => 1])->assertRedirect('/apply/form/authorization');
        $this->get('/apply/form/authorization')->assertOk()->assertDontSee('version 1')->assertDontSee('Version 1');
        $this->post('/apply/form/authorization', ['acknowledge' => 1, 'typed_name' => 'Someone Else'])->assertSessionHasErrors(['typed_name', 'drawn_signature']);
        $this->post('/apply/form/authorization', ['acknowledge' => 1, 'typed_name' => 'Jamie Rivera', 'drawn_signature' => $this->drawnSignature(blank: true)])->assertSessionHasErrors('drawn_signature');
        $this->post('/apply/form/authorization', ['acknowledge' => 1, 'typed_name' => 'Jamie Rivera', 'drawn_signature' => 'data:image/svg+xml;base64,PHN2Zz48L3N2Zz4='])->assertSessionHasErrors('drawn_signature');
        $this->post('/apply/form/authorization', ['acknowledge' => 1, 'typed_name' => '  jamie   rivera ', 'drawn_signature' => $this->drawnSignature()])->assertRedirect('/apply/form/state_notices');
        $consent = $order->fresh()->consents()->where('page_key', 'authorization')->firstOrFail();
        $signature = Document::findOrFail($consent->signature_document_id);
        $this->assertSame(['signature', 'image/png'], [$signature->category, $signature->mime]);
        Storage::disk('local')->assertExists($signature->path);
        $this->get('/apply/form/authorization')->assertSee('alt="Your signature"', false);
        // The authorization shows the applicant's own name and the client; the signed PDF is one page with just the signing details.
        $this->get('/apply/form/authorization')->assertSee('I, Jamie Rivera, acknowledge receipt')->assertSee($order->company->name);
        $pdf = app(Reports::class)->downloadAuthorization($order->fresh(), $order->creator ?? StaffUser::factory()->create())->getContent();
        $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $pdf));
        // California notice is skipped for a Georgia resident.
        $this->post('/apply/form/state_notices', ['acknowledge' => 1])->assertRedirect('/apply/form/section_employment');

        // Employment: at least one entry; "currently working" makes the end date optional, unticking needs it again.
        $this->post('/apply/form/section_employment')->assertSessionHasErrors('entries');
        $this->get('/apply/form/section_employment?entry=new')->assertOk()->assertSee('id="f-employer"', false)->assertSee('data-show-when="is_current|!=|1"', false)->assertDontSee('<x-field', false);
        // The employer's full address is asked for, with the same address lookup as Current Address (round 25).
        $this->get('/apply/form/section_employment?entry=new')->assertSee('Employer Street Address')->assertSee('data-address-search', false)->assertSee('data-postal-lookup', false);
        $this->post('/apply/form/section_employment/entries', ['employer' => 'Acme', 'position' => 'Nurse', 'city' => 'Atlanta', 'country_code' => 'US', 'start' => '2020-01', 'may_contact' => 'yes', 'is_current' => '1'])
            ->assertSessionHasErrors(['line1', 'postal_code']);
        $job = ['employer' => 'Acme', 'position' => 'Nurse', 'line1' => '1 Peachtree St', 'postal_code' => '30303', 'city' => 'Atlanta', 'country_code' => 'US', 'start' => '2020-01', 'may_contact' => 'yes'];
        $this->post('/apply/form/section_employment/entries', $job + ['is_current' => '0'])->assertSessionHasErrors('end');
        $this->post('/apply/form/section_employment/entries', $job + ['is_current' => '1', 'end' => '2019-01'])->assertSessionHasNoErrors();
        $entry = $order->entries()->where('section_key', 'employment')->first();
        $this->assertArrayNotHasKey('end', $entry->data, 'A hidden end date is not stored.');
        $this->put("/apply/form/section_employment/entries/{$entry->id}", $job + ['is_current' => '0', 'end' => '2023-06'])->assertSessionHasNoErrors();
        $this->assertSame('2023-06', $entry->fresh()->data['end']);
        $this->post('/apply/form/section_employment')->assertRedirect('/apply/form/documents');

        $this->post('/apply/form/documents/documents', ['category' => 'applicant_id', 'file' => UploadedFile::fake()->image('id.jpg')])->assertSessionHasNoErrors();
        $this->post('/apply/form/documents/documents', ['category' => 'applicant_id', 'file' => UploadedFile::fake()->create('virus.exe', 10)])->assertSessionHasErrors('file');
        $this->post('/apply/form/documents')->assertRedirect('/apply/form/review');

        $this->get('/apply/form/review')->assertOk()->assertSee('***-**-6789')->assertDontSee('123-45-6789');
        $this->post('/apply/submit')->assertSessionHasErrors('attest');
        $this->post('/apply/submit', ['attest' => 1])->assertRedirect('/apply/done');
        $this->get('/apply/done')->assertOk()->assertSee($order->reference);

        $order->refresh();
        $this->assertSame('requested', $order->status);
        $this->assertNotNull($order->submitted_at);
        $this->assertSame($order->entries()->first()->data, $order->entries()->first()->original_data);
        $this->assertSame('6789', $order->applicant->national_id_last4);
        $this->assertSame('123-45-6789', $order->applicant->national_id);

        // Personal identifiers are encrypted at rest and never in the audit history.
        $raw = DB::table('applicants')->where('id', $order->applicant_id)->first();
        $this->assertStringNotContainsString('123-45-6789', $raw->national_id);
        $this->assertStringNotContainsString('1990-04-12', $raw->date_of_birth);
        $this->assertStringNotContainsString('Acme', DB::table('applicant_entries')->value('data'));
        $this->assertFalse(AuditLog::where('new_values', 'like', '%6789%')->orWhere('new_values', 'like', '%1990-04-12%')->exists());
        $this->assertTrue(AuditLog::where('event', 'consent_signed')->where('actor_type', 'applicant')->exists());

        // The link no longer opens the form.
        $this->get("/apply/{$token}")->assertOk()->assertSee('Already Been Submitted');
        $this->get('/apply/form/welcome')->assertForbidden();
    }

    public function test_california_resident_sees_the_california_notice_and_copy_request(): void
    {
        [, $token] = $this->placeOrder($this->products(5));
        $this->get("/apply/{$token}");
        $this->post('/apply/form/welcome');
        $this->post('/apply/form/personal_details', $this->identity());
        $this->post('/apply/form/current_address', ['line1' => '1 Market St', 'postal_code' => '94105', 'country_code' => 'US', 'city' => 'San Francisco', 'state' => 'CA']);
        $this->post('/apply/form/fcra_disclosure', ['acknowledge' => 1]);
        $this->post('/apply/form/authorization', ['acknowledge' => 1, 'typed_name' => 'Jamie Rivera', 'drawn_signature' => $this->drawnSignature()]);
        $this->get('/apply/form/state_notices')->assertSee('send me a free copy');
        $this->post('/apply/form/state_notices', ['acknowledge' => 1, 'copy_requested' => 1])->assertRedirect('/apply/form/california_notice');
        $this->assertTrue(Order::first()->consents()->where('page_key', 'state_notices')->value('copy_requested'));
    }

    public function test_invalid_replaced_and_expired_links_do_not_open_the_form(): void
    {
        [$order, $token] = $this->placeOrder($this->products(5));

        $this->get('/apply/'.str_repeat('A', 48))->assertOk()->assertSee('Not Valid');

        $this->travel(15)->days();
        $this->get("/apply/{$token}")->assertSee('Expired');
        $this->travelBack();

        ApplicantInvitation::issue($order);
        $this->get("/apply/{$token}")->assertSee('Newer Link');
    }

    public function test_applicant_signs_on_screen_and_the_signature_is_merged_into_a_pdf(): void
    {
        [$order] = $this->placeOrder($this->products(5), 'client');
        $this->actingAs($this->client, 'client');
        $base = "/portal/orders/{$order->uuid}/form";

        $this->post("{$base}/welcome");
        $this->post("{$base}/personal_details", $this->identity());
        $this->post("{$base}/current_address", $this->address());
        $this->post("{$base}/fcra_disclosure", ['acknowledge' => 1]);

        $sign = "{$base}/signed_release/sign-release";
        $this->post($sign, ['typed_name' => 'Jamie Rivera', 'drawn_signature' => $this->drawnSignature()])->assertSessionHasErrors('witness_confirm');
        $this->post($sign, ['typed_name' => 'Someone Else', 'witness_confirm' => 1, 'drawn_signature' => $this->drawnSignature()])->assertSessionHasErrors('typed_name');
        $this->post($sign, ['typed_name' => 'Jamie Rivera', 'witness_confirm' => 1, 'drawn_signature' => $this->drawnSignature(blank: true)])->assertSessionHasErrors('drawn_signature');
        $this->assertSame(0, $order->documents()->where('category', 'signed_release')->count());

        $this->post($sign, ['typed_name' => ' jamie rivera ', 'witness_confirm' => 1, 'copy_requested' => 1, 'drawn_signature' => $this->drawnSignature()])
            ->assertRedirect("{$base}/state_notices");

        $doc = $order->documents()->where('category', 'signed_release')->sole();
        $this->assertSame('application/pdf', $doc->mime);
        $this->assertSame('Signed authorization - Jamie Rivera.pdf', $doc->original_name);
        $this->assertStringStartsWith('%PDF', Storage::disk($doc->disk)->get($doc->path));
        $this->assertDatabaseHas('audit_logs', ['event' => 'release_signed_on_screen', 'auditable_id' => $order->id]);

        // The free-copy choice made while signing is carried to the state notices page.
        $this->get("{$base}/state_notices")->assertOk()->assertSee('name="copy_requested" value="1" checked', false);
        $this->get("{$base}/signed_release")->assertOk()->assertSee('Signed authorization - Jamie Rivera.pdf');
    }

    public function test_client_fills_on_behalf_with_a_mandatory_signed_release(): void
    {
        [$order] = $this->placeOrder($this->products(5), 'client');
        $this->actingAs($this->client, 'client');
        $base = "/portal/orders/{$order->uuid}/form";

        // The link used by "Fill in on behalf" (no page) opens the first page.
        $this->get($base)->assertRedirect("{$base}/welcome");
        $this->get("{$base}/welcome")->assertOk()->assertSee('on behalf of');

        $this->post("{$base}/welcome");
        $this->post("{$base}/personal_details", $this->identity());
        $this->post("{$base}/current_address", $this->address());
        $this->post("{$base}/fcra_disclosure", ['acknowledge' => 1])->assertRedirect("{$base}/signed_release");

        // The e-signature page is replaced by the signed release upload.
        $this->get("{$base}/authorization")->assertNotFound();
        $this->get("{$base}/signed_release")->assertOk()->assertSeeHtmlInOrder([
            '<p>Because you are completing this form for the applicant, Data At Ease requires an Employment Screening authorization signed by the applicant.</p>',
            '<p>The applicant can sign on this screen, or you can upload a scan or photo of a signed paper copy.', 'Print a blank authorization for the applicant to sign</a>.</p>',
            'Sign on This Screen', 'Upload a Signed Copy',
        ]);
        $this->post("{$base}/signed_release", ['confirm' => 1])->assertSessionHasErrors('file');
        $this->post("{$base}/signed_release/documents", ['category' => 'signed_release', 'file' => UploadedFile::fake()->create('release.pdf', 200, 'application/pdf')])->assertSessionHasNoErrors();
        $this->post("{$base}/signed_release")->assertSessionHasErrors('confirm');
        $this->post("{$base}/signed_release", ['confirm' => 1])->assertRedirect("{$base}/state_notices");

        $this->post("{$base}/state_notices", ['acknowledge' => 1]);
        $this->post("{$base}/documents");
        $this->post('/portal/orders/'.$order->uuid.'/submit', ['attest' => 1])->assertRedirect("/portal/orders/{$order->uuid}");

        $order->refresh();
        $this->assertSame('requested', $order->status);
        $this->assertSame('client', $order->fill_mode);
        $this->assertSame($this->client->id, $order->consents()->first()->on_behalf_by_id);
        $this->get("/portal/orders/{$order->uuid}")->assertOk()->assertSee('***-**-6789')->assertSee('release.pdf');
    }

    public function test_orders_are_isolated_between_clients(): void
    {
        [$order] = $this->placeOrder($this->products(5));
        $intruder = ClientUser::factory()->create();
        $intruder->assignRole('Client Administrator');

        $this->actingAs($intruder, 'client')->get("/portal/orders/{$order->uuid}")->assertNotFound();
        $this->actingAs($intruder, 'client')->get("/portal/orders/{$order->uuid}/form/welcome")->assertNotFound();
        $this->actingAs($intruder, 'client')->get('/portal/orders')->assertDontSee('Jamie');
    }

    public function test_client_cannot_order_retired_products_or_another_clients_bundle(): void
    {
        $retired = Product::where('status', 'retired')->value('id');
        $otherBundle = Company::factory()->create()->bundles()->create(['name' => 'Theirs']);

        $this->actingAs($this->client, 'client')->post('/portal/orders', [
            'first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.com', 'products' => [$retired], 'fill_mode' => 'applicant',
        ])->assertSessionHasErrors('products.0');
        $this->actingAs($this->client, 'client')->post('/portal/orders', [
            'first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.com', 'bundle_id' => $otherBundle->id, 'fill_mode' => 'applicant',
        ])->assertSessionHasErrors('bundle_id');
    }

    public function test_client_order_pages_render(): void
    {
        $this->placeOrder($this->products(3));
        $this->actingAs($this->client, 'client');

        $this->get('/portal/orders')->assertOk()->assertSee('Jamie Rivera');
        $this->get('/portal/orders/new')->assertOk();
        $this->get('/portal')->assertOk()->assertSee('Jamie Rivera');
        $this->get('/portal/orders/'.Order::first()->uuid)->assertOk()->assertSee('Waiting for the applicant')->assertDontSee('turnaround');
    }

    public function test_new_consent_wording_reaches_unsigned_orders_and_signed_ones_keep_their_text(): void
    {
        [$unsigned] = $this->placeOrder($this->products(5));
        $signed = app(OrderPlacement::class)->place($this->client->company, $this->client, ['first_name' => 'Al', 'last_name' => 'Ng', 'email' => 'al@example.com'],
            [Product::where('legacy_id', 5)->value('id')], null, 'applicant');
        $signed->consents()->create(['page_key' => 'authorization', 'consent_document_version_id' => ConsentDocumentVersion::value('id'), 'text_sha256' => str_repeat('a', 64), 'typed_name' => 'Al Ng', 'signed_at' => now()]);
        $before = $unsigned->form_template_version_id;

        ConsentDocument::where('key', 'fcra_authorization')->first()->publishVersion('I, {applicant}, authorize {company} (new text).', 'Counsel update');

        $this->actingAs($this->client, 'client')->get("/portal/orders/{$unsigned->uuid}/release")->assertOk()
            ->assertSee('I, '.$unsigned->applicant->fullName().', authorize '.$this->client->company->name.' (new text).')->assertSee('Disclosure and Authorization');
        $this->assertNotSame($before, $unsigned->fresh()->form_template_version_id);
        $this->get("/portal/orders/{$signed->uuid}/release")->assertOk()->assertDontSee('(new text)');
        $this->assertSame($before, $signed->fresh()->form_template_version_id, 'Signed orders keep the text that was signed.');

        $new = app(OrderPlacement::class)->place($this->client->company, $this->client, ['first_name' => 'Bo', 'last_name' => 'Li', 'email' => 'bo@example.com'],
            [Product::where('legacy_id', 5)->value('id')], null, 'applicant');
        $this->assertStringContainsString('(new text)', $new->releasePages()->first()['consent']['body']);
        $this->assertSame(2, FormTemplateVersion::count(), 'One new form version, not one per order.');
    }

    public function test_signed_authorization_pdf_always_states_the_handwritten_signature(): void
    {
        Storage::fake('local');
        [$order] = $this->placeOrder($this->products(5), 'client');
        $version = DB::table('consent_document_versions')->value('id');
        $consent = $order->consents()->create(['page_key' => 'authorization', 'consent_document_version_id' => $version, 'text_sha256' => str_repeat('a', 64),
            'typed_name' => 'Jamie Rivera', 'signed_at' => now(), 'ip_address' => '203.0.113.5']);
        $render = fn () => view('reports.authorization', ['order' => $order->fresh(), 'consents' => $order->consents()->with('version.document')->get(),
            'release' => $order->documents()->where('category', 'signed_release')->first(), 'title' => 'Signed Disclosure and Authorization', 'compact' => true,
            'reports' => app(Reports::class), 'generatedAt' => now()])->render();

        // Typed only: said plainly instead of leaving the line out.
        $this->assertStringContainsString('Typed electronic signature only', $render());

        // An uploaded signed copy is pointed to.
        Document::storeContents($order, '%PDF-1.4', 'signed-copy.pdf', 'application/pdf', 'signed_release', $this->client);
        $this->assertStringContainsString('Handwritten, on the signed authorization uploaded', $render());

        // The applicant's signature drawn on screen for this order is used.
        [$png] = DrawnSignature::decode($this->drawnSignature());
        DrawnSignature::store($order, $png, $this->client);
        $this->assertStringContainsString('<img src="data:image/png;base64,', $render());
    }

    public function test_on_behalf_signature_page_also_takes_the_applicants_handwritten_signature(): void
    {
        Storage::fake('local');
        [$order] = $this->placeOrder($this->products(5), 'client');
        // An older form version whose signature page was not applicant-only (filled on behalf with a typed name only).
        $pages = collect($order->formVersion->pages)->map(fn ($p) => $p['key'] === 'authorization' ? ['applicant_only' => false] + $p : $p)->all();
        DB::table('form_template_versions')->where('id', $order->form_template_version_id)->update(['pages' => json_encode($pages)]);
        foreach (['welcome', 'personal_details', 'current_address', 'fcra_disclosure'] as $k) {
            $order->progress()->create(['page_key' => $k, 'completed_by_role' => 'client', 'completed_at' => now()]);
        }
        $url = "/portal/orders/{$order->uuid}/form/authorization";
        $this->actingAs($this->client, 'client')->get($url)->assertOk()->assertSee('Applicant Signs Here')->assertSee('data-sign-pad', false);
        $this->post($url, ['acknowledge' => 1, 'typed_name' => 'Jamie Rivera'])->assertSessionHasErrors(['drawn_signature']);
        $this->post($url, ['acknowledge' => 1, 'typed_name' => 'Jamie Rivera', 'drawn_signature' => $this->drawnSignature()])->assertSessionHasNoErrors();
        $this->assertNotNull($order->consents()->where('page_key', 'authorization')->value('signature_document_id'));
    }
}
