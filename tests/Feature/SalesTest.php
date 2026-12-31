<?php

namespace Tests\Feature;

use App\Models\ClientUser;
use App\Models\SalesContact;
use App\Models\SalesLead;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SalesTest extends TestCase
{
    public function test_staff_track_outreach_by_company_with_timed_entries(): void
    {
        Carbon::setTestNow('2027-01-05 10:15:00');
        $owner = $this->signInStaff();

        $this->get('/ops/sales')->assertOk()->assertSee('No companies yet');
        $this->post('/ops/sales', ['company_name' => 'Acme Logistics', 'person_name' => 'Jane Doe', 'email' => 'Jane@Acme.test', 'phone' => '4045551234', 'link' => 'linkedin.com/in/jane-doe', 'note' => 'Sent an introduction email.'])
            ->assertRedirect();
        $lead = SalesLead::firstOrFail();
        $entry = $lead->contacts()->firstOrFail();
        $this->assertSame('jane@acme.test', $entry->email);
        $this->assertSame('404-555-1234', $entry->phone);
        $this->assertSame('https://linkedin.com/in/jane-doe', $entry->link);
        $this->assertSame($owner->id, $entry->staff_user_id);
        $this->assertSame('2027-01-05 10:15:00', $entry->created_at->format('Y-m-d H:i:s'));

        // A second attempt later; adding the same company again (any capitalization) adds to it instead of a duplicate.
        Carbon::setTestNow('2027-01-12 14:30:00');
        $this->post("/ops/sales/{$lead->id}/entries", ['person_name' => 'Jane Doe', 'note' => 'Followed up by phone.'])->assertSessionHas('status');
        $this->post('/ops/sales', ['company_name' => 'acme logistics ', 'person_name' => 'Bob Ray'])->assertSessionHas('status', fn ($s) => str_contains($s, 'already in the list'));
        $this->assertSame(1, SalesLead::count());
        $this->assertSame(3, $lead->contacts()->count());
        $this->assertSame('2027-01-12 14:30:00', $lead->fresh()->last_contact_at->format('Y-m-d H:i:s'));

        // The list shows one row per company; the company page shows every entry with a safe link.
        $this->get('/ops/sales')->assertOk()->assertSee('Acme Logistics')->assertSee('Bob Ray')->assertSee('01/12/2027');
        $this->get('/ops/sales?q=jane@acme')->assertOk()->assertSee('Acme Logistics');
        $this->get('/ops/sales?q=nothing')->assertOk()->assertSee('No companies match');
        $this->get("/ops/sales/{$lead->id}")->assertOk()->assertSee('Followed up by phone.')->assertSee('mailto:jane@acme.test', false)
            ->assertSee('href="https://linkedin.com/in/jane-doe" target="_blank" rel="noopener noreferrer nofollow"', false)->assertSee('2:30 PM');

        // An empty entry and an unsafe link are refused.
        $this->post("/ops/sales/{$lead->id}/entries", [])->assertSessionHasErrors('person_name');
        $this->post("/ops/sales/{$lead->id}/entries", ['link' => 'javascript:alert(1)'])->assertSessionHasErrors('link');

        // Edit and remove an entry; rename the company.
        $this->put("/ops/sales/{$lead->id}/entries/{$entry->id}", ['person_name' => 'Jane Doe', 'email' => 'jane.doe@acme.test'])->assertRedirect();
        $this->assertSame('jane.doe@acme.test', $entry->fresh()->email);
        $this->put("/ops/sales/{$lead->id}/entries/{$entry->id}", [])->assertSessionHasErrors('person_name', null, 'contact'.$entry->id);
        $this->delete("/ops/sales/{$lead->id}/entries/{$entry->id}")->assertSessionHas('status');
        $this->assertSoftDeleted($entry);
        $this->put("/ops/sales/{$lead->id}", ['company_name' => 'Acme Logistics LLC', 'notes' => 'Decision maker: Jane.'])->assertSessionHas('status');
        $this->get("/ops/sales/{$lead->id}")->assertSee('Acme Logistics LLC')->assertSee('Decision maker: Jane.');
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => (new SalesLead)->getMorphClass(), 'auditable_id' => $lead->id, 'event' => 'updated']);

        // An entry of another company cannot be reached through this one.
        $other = SalesLead::create(['company_name' => 'Other Co']);
        $foreign = $other->contacts()->create(['person_name' => 'X']);
        $this->delete("/ops/sales/{$lead->id}/entries/{$foreign->id}")->assertNotFound();
        $this->assertNotSoftDeleted($foreign);

        $this->delete("/ops/sales/{$lead->id}")->assertRedirect('/ops/sales');
        $this->assertSoftDeleted($lead);
        $this->assertSame(0, SalesContact::where('sales_lead_id', $lead->id)->count());
        Carbon::setTestNow();
    }

    public function test_sales_needs_its_permission_and_is_never_in_the_client_portal(): void
    {
        $this->signInStaff('Operations');
        $this->get('/ops/sales')->assertForbidden();
        $this->get('/ops')->assertOk()->assertDontSee('href="'.route('ops.sales.index').'"', false);

        $this->signInStaff();
        $this->get('/ops')->assertOk()->assertSee('href="'.route('ops.sales.index').'"', false);

        auth()->guard('staff')->forgetUser();
        $this->actingAs(ClientUser::factory()->create(), 'client')->get('/ops/sales')->assertRedirect();
    }
}
