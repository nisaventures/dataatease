<?php

namespace Tests\Feature;

use App\Models\ClientUser;
use App\Support\DashboardLayout;
use Tests\TestCase;

class DashboardLayoutTest extends TestCase
{
    public function test_staff_move_resize_collapse_hide_and_reset_widgets(): void
    {
        $me = $this->signInStaff();
        $this->get('/ops')->assertOk()->assertSee('Customize View')->assertSee('data-widget="status"', false)
            ->assertSee('My Open Searches')->assertDontSee('id="time_off-widget"', false) // optional widgets start hidden
            ->assertDontSee('Client Messages');
        $html = $this->get('/ops')->getContent();
        $this->assertStringContainsString('data-widget-locked', $html);
        $this->assertStringNotContainsString('Collapse Order Status', $html, 'Order Status cannot be collapsed.');
        $this->assertStringNotContainsString('value="status" checked', $html, 'Order Status is not offered in Customize View.');
        $this->assertStringContainsString('data-customize-up', $html);

        // From the page: new order, a width, a height and a collapsed widget.
        $this->putJson('/ops/dashboard/layout', ['widgets' => [
            ['key' => 'workload', 'cols' => 5, 'height' => 320, 'collapsed' => false],
            ['key' => 'status', 'cols' => 12, 'height' => null, 'collapsed' => false],
            ['key' => 'activity', 'cols' => 2, 'height' => 99999 > 5000 ? 5000 : 0, 'collapsed' => true],
            ['key' => 'nonsense', 'cols' => 6],
        ]])->assertOk();
        $layout = collect(DashboardLayout::for('ops', $me))->keyBy('key');
        // Order Status is locked: always first and full width, whatever is sent.
        $this->assertSame(['status', 'workload', 'activity'], array_slice(array_column(DashboardLayout::for('ops', $me), 'key'), 0, 3));
        $this->putJson('/ops/dashboard/layout', ['widgets' => [['key' => 'status', 'cols' => 4, 'height' => 300]]])->assertOk();
        $this->assertSame([12, null, true], [collect(DashboardLayout::for('ops', $me))->firstWhere('key', 'status')['cols'], collect(DashboardLayout::for('ops', $me))->firstWhere('key', 'status')['height'], collect(DashboardLayout::for('ops', $me))->firstWhere('key', 'status')['locked']]);
        $this->assertSame([5, 320], [$layout['workload']['cols'], $layout['workload']['height']]);
        $this->assertSame([3, 1600, true], [$layout['activity']['cols'], $layout['activity']['height'], $layout['activity']['collapsed']]); // limits applied
        $this->assertFalse($layout->has('nonsense'));
        $this->get('/ops')->assertSee('data-height="320"', false)->assertSee('span-c5', false)->assertSee('aria-label="Expand Recent Activity"', false);

        // Customize View: show Who Is Off, hide Workload, make Client Messages full width.
        $shown = collect(DashboardLayout::for('ops', $me))->where('hidden', false)->pluck('key')->reject(fn ($k) => $k === 'workload')->push('time_off')->values()->all();
        $this->put('/ops/dashboard/layout', ['customize' => 1, 'shown' => $shown, 'cols' => ['my_searches' => 12], 'order' => ['time_off', 'clients', 'trend']])->assertRedirect('/ops');
        $this->assertSame(['status', 'time_off', 'clients', 'trend'], array_slice(array_column(DashboardLayout::for('ops', $me), 'key'), 0, 4), 'Up and Down order; Order Status stays first.');
        $this->assertSame(12, collect(DashboardLayout::for('ops', $me))->firstWhere('key', 'my_searches')['cols']);
        $this->get('/ops')->assertSee('id="time_off-widget"', false)->assertDontSee('id="workload-widget"', false)->assertSee('Nobody is off in the next 7 days.');

        // Layouts belong to one person; reset brings back the standard one.
        $other = $this->signInStaff('Operations');
        $this->assertFalse(collect(DashboardLayout::for('ops', $other))->firstWhere('key', 'workload')['hidden']);
        $this->actingAs($me, 'staff')->post('/ops/dashboard/layout/reset')->assertRedirect('/ops');
        $this->assertSame(array_keys(DashboardLayout::WIDGETS['ops']), array_column(DashboardLayout::for('ops', $me), 'key'));
    }

    public function test_view_as_client_menu_on_the_operations_dashboard(): void
    {
        $this->signInStaff();
        $company = ClientUser::factory()->create()->company;
        // Only Sign In acts (it asks for a user and a reason); the client name is not a link.
        $this->get('/ops')->assertOk()->assertSee('View As Client')
            ->assertDontSee(route('ops.clients.preview', $company), false)
            ->assertSee(route('ops.clients.show', [$company, 'sign-in' => 1]), false);

        // Operations staff may not view as a client: no menu.
        $this->signInStaff('Operations');
        $this->get('/ops')->assertOk()->assertDontSee('View As Client')->assertDontSee(route('ops.clients.show', [$company, 'sign-in' => 1]), false);
    }

    public function test_client_dashboard_has_its_own_widgets_and_layout(): void
    {
        $client = ClientUser::factory()->create();
        $client->assignRole('Client Administrator');
        $this->actingAs($client, 'client')->get('/portal')->assertOk()->assertSee('Customize View')->assertSee('Quick Actions')->assertSee('Batch Order');
        $this->putJson('/portal/dashboard/layout', ['widgets' => [['key' => 'company', 'cols' => 12, 'collapsed' => true]]])->assertOk();
        $this->assertSame(['status', 'company'], array_slice(array_column(DashboardLayout::for('portal', $client), 'key'), 0, 2));
        $this->put('/portal/dashboard/layout', ['customize' => 1, 'shown' => ['invoices', 'reports_ready']])->assertRedirect('/portal');
        $this->get('/portal')->assertSee('No open invoices.')->assertSee('No completed reports yet.')->assertDontSee('id="recent-widget"', false);

        // The staff endpoint is not reachable with a client session.
        $this->putJson('/ops/dashboard/layout', ['widgets' => [['key' => 'status']]])->assertUnauthorized();
    }
}
