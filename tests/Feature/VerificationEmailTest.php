<?php

namespace Tests\Feature;

use App\Mail\VerificationRequest;
use App\Models\AuditLog;
use App\Models\ClientUser;
use App\Models\Order;
use App\Models\Product;
use App\Models\SearchAttempt;
use App\Models\VerificationTemplate;
use App\Services\OrderPlacement;
use Database\Seeders\ConsentDocumentSeeder;
use Database\Seeders\DefaultFormTemplateSeeder;
use Database\Seeders\ProductCatalogSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class VerificationEmailTest extends TestCase
{
    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ConsentDocumentSeeder::class, ProductCatalogSeeder::class, DefaultFormTemplateSeeder::class]);
        Notification::fake();
        Mail::fake();
        $client = ClientUser::factory()->create();
        $client->assignRole('Client Administrator');
        $this->order = app(OrderPlacement::class)->place($client->company, $client, ['first_name' => 'Jamie', 'last_name' => 'Rivera', 'email' => 'jamie@example.com'],
            Product::whereIn('legacy_id', [2, 3])->pluck('id')->all(), null, 'applicant');
        $this->order->applicant->update(['national_id' => '123-45-6789', 'id_country' => 'US', 'date_of_birth' => '1990-04-12', 'phone' => '404-555-0101']);
        $this->order->entries()->create(['section_key' => 'employment', 'data' => ['employer' => 'Acme Corp', 'position' => 'Nurse', 'city' => 'Atlanta', 'country_code' => 'US', 'start' => '2020-01', 'is_current' => '1', 'may_contact' => 'yes']]);
        $this->order->entries()->create(['section_key' => 'education', 'data' => ['institution' => 'Georgia State University', 'degree' => 'BSN', 'city' => 'Atlanta', 'country_code' => 'US', 'graduated' => 'yes', 'graduation' => '2019-05']]);
    }

    public function test_templates_are_managed_by_super_admin_with_placeholders(): void
    {
        $this->signInStaff();
        $this->get('/ops/verification-templates')->assertOk()->assertSee('Employment Verification Request')->assertSee('{ssn_last4}')->assertSee('{employer}');
        $this->post('/ops/verification-templates', ['name' => 'Payroll SSN check', 'section' => 'employment', 'subject' => 'Check {applicant_name}', 'body' => 'SSN {ssn}', 'is_active' => 1])->assertRedirect();
        $t = VerificationTemplate::where('name', 'Payroll SSN Check')->firstOrFail();
        $this->assertTrue($t->usesFullSsn());
        $this->post('/ops/verification-templates', ['name' => '', 'subject' => '', 'body' => ''])->assertSessionHasErrorsIn('newTemplate', ['name', 'subject', 'body']);
        $this->put("/ops/verification-templates/{$t->id}", ['name' => 'Payroll SSN check', 'section' => 'employment', 'subject' => 'Check', 'body' => 'SSN {ssn}', 'is_active' => 0])->assertRedirect();
        $this->assertFalse($t->fresh()->is_active);
        $this->delete("/ops/verification-templates/{$t->id}")->assertRedirect();
        $this->assertDatabaseMissing('verification_templates', ['id' => $t->id]);

        $this->signInStaff('Operations');
        $this->get('/ops/verification-templates')->assertForbidden();
    }

    public function test_staff_compose_from_an_entry_and_send(): void
    {
        $this->signInStaff('Operations');
        $employer = $this->order->entries()->where('section_key', 'employment')->first();
        $school = $this->order->entries()->where('section_key', 'education')->first();

        $this->get("/ops/cases/{$this->order->uuid}?tab=applicant")->assertOk()
            ->assertSee(route('ops.cases.verification-email', [$this->order, $employer->id]), false)
            ->assertSee('Education Verification Request');

        // A second employment template: still one button per employer, the template is chosen on the email page.
        $extra = VerificationTemplate::where('section', 'employment')->first()->replicate()->fill(['name' => 'Second Template']);
        $extra->save();
        $this->get("/ops/cases/{$this->order->uuid}?tab=applicant")->assertOk()->assertSee('Send Verification Email')->assertDontSee('Second Template');
        $this->get("/ops/cases/{$this->order->uuid}/entries/{$employer->id}/verification-email")->assertOk()->assertSee('Second Template');
        $extra->delete();

        $page = $this->get("/ops/cases/{$this->order->uuid}/entries/{$employer->id}/verification-email")->assertOk();
        $draft = $page->viewData('draft');
        $this->assertSame('Employment verification request – Jamie Rivera ('.$this->order->reference.')', $draft['subject']);
        $this->assertStringContainsString('Employer: Acme Corp', $draft['body']);
        $this->assertStringContainsString('Last four digits of SSN: 6789', $draft['body']);
        $this->assertStringContainsString('Date of birth: 04/12/1990', $draft['body']);
        $this->assertStringContainsString('to present', $draft['body']);
        $this->assertStringContainsString('Institution: Georgia State University', $this->get("/ops/cases/{$this->order->uuid}/entries/{$school->id}/verification-email")->viewData('draft')['body']);

        $this->post("/ops/cases/{$this->order->uuid}/entries/{$employer->id}/verification-email", ['template_id' => 1, 'to' => 'not-an-email', 'subject' => 'x', 'body' => 'y'])->assertSessionHasErrors('to');
        $this->post("/ops/cases/{$this->order->uuid}/entries/{$employer->id}/verification-email", [
            'template_id' => VerificationTemplate::where('section', 'employment')->value('id'), 'to' => 'hr@acme.test', 'cc' => 'ops@dataatease.test',
            'subject' => $draft['subject'], 'body' => $draft['body']."\nEdited by staff.",
        ])->assertRedirect()->assertSessionHas('status');

        Mail::assertSent(VerificationRequest::class, fn ($m) => $m->hasTo('hr@acme.test') && $m->hasCc('ops@dataatease.test') && str_contains($m->text, 'Edited by staff.'));
        $attempt = SearchAttempt::firstOrFail();
        $this->assertSame(['email', 'hr@acme.test', 'sent', $employer->id], [$attempt->method, $attempt->contact, $attempt->outcome, $attempt->applicant_entry_id]);
        $log = AuditLog::where('event', 'verification_email_sent')->firstOrFail();
        $this->assertSame('hr@acme.test', $log->new_values['to']);
        $this->assertArrayNotHasKey('body', $log->new_values);
    }

    public function test_full_ssn_templates_warn_and_are_audited(): void
    {
        $this->signInStaff();
        $t = VerificationTemplate::create(['name' => 'With SSN', 'section' => 'employment', 'subject' => 'S', 'body' => 'SSN: {ssn}', 'is_active' => true]);
        $employer = $this->order->entries()->where('section_key', 'employment')->first();
        $page = $this->get("/ops/cases/{$this->order->uuid}/entries/{$employer->id}/verification-email?template={$t->id}")->assertOk()->assertSee('includes the applicant');
        $this->assertSame('SSN: 123-45-6789', $page->viewData('draft')['body']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'national_id_viewed', 'auditable_id' => $this->order->applicant_id]);

        $this->app['auth']->forgetGuards();
        $client = ClientUser::where('company_id', $this->order->company_id)->first();
        $this->actingAs($client, 'client')->get("/ops/cases/{$this->order->uuid}/entries/{$employer->id}/verification-email")->assertRedirect();
    }
}
