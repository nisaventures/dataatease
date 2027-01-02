<?php

namespace Tests\Feature;

use App\Models\ClientUser;
use App\Models\StaffUser;
use Tests\TestCase;

/** Round 27: refused pages show a popup on the page the user came from, or a branded 403 page. */
class PermissionDeniedTest extends TestCase
{
    public function test_a_refused_link_returns_to_the_previous_page_with_a_permission_popup(): void
    {
        $staff = StaffUser::factory()->withTwoFactor('JBSWY3DPEHPK3PXP')->create();
        $staff->givePermissionTo('cases.view');

        $from = route('ops.dashboard');
        $this->actingAs($staff, 'staff')->withHeader('referer', $from)->get(route('ops.clients.index'))
            ->assertRedirect($from)->assertSessionHas('permission_denied', 'ops');
        $this->get($from)->assertOk()->assertSee('You Do Not Have Permission')->assertSee('Contact management if you need access.')
            ->assertSee('data-open-on-load', false);
        $this->get($from)->assertDontSee('You Do Not Have Permission');

        // Typed in with no page to return to: a branded 403 page, not the bare framework one.
        $this->withHeader('referer', '')->get(route('ops.clients.index'))->assertForbidden()
            ->assertSee('You Do Not Have Permission')->assertSee('Operations Console')->assertDontSee('User does not have the right permissions');
        // A link from another site is not followed back.
        $this->withHeader('referer', 'https://example.com/ops/x')->get(route('ops.clients.index'))->assertForbidden();
    }

    public function test_clients_are_told_to_contact_their_administrator(): void
    {
        $client = ClientUser::factory()->create()->fresh();
        $client->assignRole('Client Manager');
        $from = route('portal.orders.index');
        $this->actingAs($client, 'client')->withHeader('referer', $from)->get(route('portal.team.index'))
            ->assertRedirect($from);
        $this->get($from)->assertSee('Contact your company administrator if you need access.')->assertDontSee('management');
    }

    public function test_dashboard_view_as_client_needs_every_permission_its_sign_in_link_uses(): void
    {
        $staff = StaffUser::factory()->withTwoFactor('JBSWY3DPEHPK3PXP')->create();
        $staff->givePermissionTo(['clients.sign-in-as']);
        $this->actingAs($staff, 'staff')->get(route('ops.dashboard'))->assertOk()->assertDontSee('View As Client');
        $staff->givePermissionTo(['clients.view', 'clients.impersonate-view']);
        $this->get(route('ops.dashboard'))->assertSee('View As Client');
    }

    public function test_missing_pages_use_the_branded_page(): void
    {
        $this->get('/portal/no-such-page')->assertNotFound()->assertSee('Page Not Found')->assertSee('Go Back');
    }
}
