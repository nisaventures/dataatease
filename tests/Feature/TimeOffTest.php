<?php

namespace Tests\Feature;

use App\Models\ClientUser;
use App\Models\Holiday;
use App\Models\TimeOffRequest;
use App\Notifications\PlatformNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TimeOffTest extends TestCase
{
    public function test_staff_request_time_off_and_the_owner_reviews_it(): void
    {
        Notification::fake();
        $owner = $this->signInStaff();
        $employee = $this->signInStaff('Operations');

        // Mon 2027-01-04 to Fri 2027-01-08: 5 working days. A Sunday-only request needs no time off (Saturdays count).
        $this->post('/ops/time-off', ['type' => 'vacation', 'start_date' => '01/10/2027', 'end_date' => '01/10/2027', 'duration' => 'full_day'])->assertSessionHasErrors('start_date');
        $this->post('/ops/time-off', ['type' => 'vacation', 'start_date' => '01/04/2027', 'end_date' => '01/05/2027', 'duration' => 'half_day_am'])->assertSessionHasErrors('duration');
        $this->post('/ops/time-off', ['type' => 'vacation', 'start_date' => '01/04/2027', 'end_date' => '01/08/2027', 'duration' => 'full_day', 'reason' => 'Family trip'])->assertSessionHas('status');
        $this->post('/ops/time-off', ['type' => 'sick', 'start_date' => '02/01/2027', 'duration' => 'half_day_pm'])->assertSessionHas('status');
        $vacation = TimeOffRequest::where('type', 'vacation')->firstOrFail();
        $this->assertSame(5.0, $vacation->days);
        $this->assertSame(0.5, TimeOffRequest::where('type', 'sick')->value('days'));
        Notification::assertSentTo($owner, PlatformNotification::class, fn ($n) => $n->event === 'time_off_requested');

        // Employees cannot review; the page shows only their own requests.
        $this->put("/ops/time-off/{$vacation->id}/review", ['decision' => 'approved'])->assertForbidden();
        $this->get('/ops/time-off')->assertOk()->assertSee('My Requests')->assertDontSee('Waiting for Review');

        $this->actingAs($owner, 'staff');
        $this->get('/ops/time-off')->assertOk()->assertSee('Waiting for Review')->assertSee($employee->name);
        $this->put("/ops/time-off/{$vacation->id}/review", ['decision' => 'approved', 'review_note' => 'Enjoy'])->assertSessionHas('status');
        $this->assertSame('approved', $vacation->fresh()->status);
        Notification::assertSentTo($employee, PlatformNotification::class, fn ($n) => $n->event === 'time_off_reviewed' && str_contains($n->subject, 'approved'));

        $page = $this->get('/ops/time-off?year=2027')->assertOk();
        $row = collect($page->viewData('summary'))->firstWhere('staff.id', $employee->id);
        $this->assertSame(5.0, $row['approved']);
        $this->assertSame(5.0, $row['months'][1]);
        $this->assertSame(0.5, $row['pending']);
        $this->get('/ops/time-off?year=2027&month=2')->assertOk()->assertViewHas('summary', fn ($s) => $s[0]['approved'] === 0.0 && $s[0]['pending'] === 0.5);
    }

    public function test_saturdays_count_only_three_types_and_my_days_off_summary(): void
    {
        $employee = $this->signInStaff('Operations');

        // Mon 2027-01-04 to Sun 2027-01-10: Saturday counts, Sunday does not = 6 days.
        $this->assertSame(6.0, TimeOffRequest::workingDays('2027-01-04', '2027-01-10', 'full_day'));
        $this->assertSame(1.0, TimeOffRequest::workingDays('2027-01-09', '2027-01-09', 'full_day'));
        // Holidays count like any other day: only Sundays are excluded.
        Holiday::create(['date' => '2027-01-08', 'name' => 'Office closed']);
        $this->assertSame(6.0, TimeOffRequest::workingDays('2027-01-04', '2027-01-10', 'full_day'));

        // Only Vacation, Sick and Other are offered; an older "Personal" request still shows by name and counts as Other.
        $this->get('/ops/time-off')->assertOk()->assertSee('<option value="vacation"', false)->assertSee('<option value="sick"', false)
            ->assertSee('<option value="other"', false)->assertDontSee('<option value="personal"', false)->assertDontSee('Bereavement')
            ->assertSee('Sundays are not counted as days off.')->assertDontSee('Saturdays are');
        $this->post('/ops/time-off', ['type' => 'personal', 'start_date' => '01/04/2027', 'duration' => 'full_day'])->assertSessionHasErrors('type');

        $year = now()->year;
        $monday = Carbon::parse("first monday of january {$year}")->toDateString();
        $old = TimeOffRequest::create(['staff_user_id' => $employee->id, 'type' => 'personal', 'start_date' => $monday, 'end_date' => $monday, 'duration' => 'full_day', 'days' => 1, 'status' => 'approved']);
        // A request saved before Saturdays counted (stored 5 days for Mon–Sat): shown with today's count.
        $week = TimeOffRequest::create(['staff_user_id' => $employee->id, 'type' => 'vacation', 'start_date' => "{$year}-02-01", 'end_date' => "{$year}-02-07", 'duration' => 'full_day', 'days' => 5, 'status' => 'approved']);
        $expected = TimeOffRequest::workingDays("{$year}-02-01", "{$year}-02-07", 'full_day');
        $this->assertSame($expected, $week->fresh()->days);
        $this->assertSame('Personal', $old->typeLabel());
        $this->assertSame('other', $old->reportType());

        $page = $this->get("/ops/time-off?my={$year}")->assertOk()->assertSee('My Days Off')->assertSee('Approved days off in '.$year);
        $totals = $page->viewData('myTotals');
        $this->assertSame($expected + 1.0, $totals['approved']);
        $this->assertSame(1.0, $totals['types']['other']);
        $this->assertSame($expected, $totals['types']['vacation']);
        $this->get('/ops/time-off?my=month')->assertOk()->assertViewHas('myChoice', 'month');
        $this->get('/ops/time-off?my=nonsense')->assertOk()->assertViewHas('myChoice', 'ytd');
    }

    public function test_who_is_off_widget_switches_to_pto_balance_for_reviewers(): void
    {
        $owner = $this->signInStaff();
        $employee = $this->signInStaff('Operations');
        $monday = Carbon::parse('first monday of january '.now()->year)->toDateString();
        TimeOffRequest::create(['staff_user_id' => $employee->id, 'type' => 'sick', 'start_date' => $monday, 'end_date' => $monday, 'duration' => 'full_day', 'days' => 1, 'status' => 'approved']);

        // An employee without the review permission only sees Who Is Off.
        $this->get('/ops?off=pto')->assertOk()->assertViewHas('offView', 'who')->assertDontSee('PTO Balance');

        $this->actingAs($owner, 'staff');
        $page = $this->get('/ops?off=pto&pto=year')->assertOk()->assertViewHas('offView', 'pto')->assertViewHas('ptoPeriod', 'year');
        $row = $page->viewData('ptoBalance')->firstWhere('staff.id', $employee->id);
        $this->assertSame(1.0, $row['types']['sick']);
        $this->assertSame(1.0, $row['total']);
        $this->assertNull($page->viewData('ptoBalance')->firstWhere('staff.id', $owner->id), 'Owners take no time off, so they are not listed (round 26).');
        $this->get('/ops?off=pto&pto=nonsense')->assertOk()->assertViewHas('ptoPeriod', 'month');
    }

    public function test_holidays_and_email_are_not_in_the_sidebar(): void
    {
        $this->signInStaff();
        $this->get('/ops')->assertOk()->assertDontSee('>Holidays<', false)->assertDontSee('href="'.route('ops.email.index').'" class="nav-link"', false)->assertSee('Team Management');
    }

    public function test_owner_sees_pending_requests_badge_and_takes_no_time_off_and_approved_cannot_be_canceled(): void
    {
        $owner = $this->signInStaff();
        $employee = $this->signInStaff('Operations');
        $this->post('/ops/time-off', ['type' => 'vacation', 'start_date' => '01/04/2027', 'end_date' => '01/05/2027', 'duration' => 'full_day'])->assertSessionHas('status');
        $this->post('/ops/time-off', ['type' => 'sick', 'start_date' => '01/11/2027', 'duration' => 'full_day'])->assertSessionHas('status');
        $this->assertSame(2, $owner->notifications()->count(), 'In-app notifications for the Owner (no fake: real delivery).');
        // An old Owner request from before this change is ignored everywhere.
        TimeOffRequest::create(['staff_user_id' => $owner->id, 'type' => 'vacation', 'start_date' => '2027-01-06', 'end_date' => '2027-01-06', 'duration' => 'full_day', 'days' => 1, 'status' => 'pending']);

        $this->actingAs($owner, 'staff');
        $this->assertSame(2, TimeOffRequest::waitingForReview());
        $page = $this->get('/ops/time-off?year=2027')->assertOk()
            ->assertDontSee('Request Time Off')->assertDontSee('My Requests')->assertDontSee('My Days Off')
            ->assertSee('Team Management')->assertSee('2 time off requests waiting for review');
        $this->assertCount(2, $page->viewData('pending'));
        $this->assertSame([$employee->id], collect($page->viewData('summary'))->pluck('staff.id')->all());
        $this->assertFalse($page->viewData('staffList')->contains('id', $owner->id));
        $this->post('/ops/time-off', ['type' => 'vacation', 'start_date' => '02/01/2027', 'duration' => 'full_day'])->assertForbidden();
        $this->get('/ops')->assertOk()->assertSee('2 time off requests waiting for review');

        $vacation = TimeOffRequest::where('staff_user_id', $employee->id)->where('type', 'vacation')->first();
        $this->put("/ops/time-off/{$vacation->id}/review", ['decision' => 'approved']);
        $this->get('/ops')->assertSee('1 time off request waiting for review');

        // The employee cannot cancel approved time off (no button, and the server refuses); a pending one can be withdrawn.
        $this->actingAs($employee, 'staff');
        $this->get('/ops/time-off')->assertOk()->assertSee('My Requests')->assertDontSee('time off requests waiting');
        $page = $this->get('/ops/time-off')->getContent();
        $this->assertStringNotContainsString(route('ops.time-off.cancel', $vacation->id).'"', $page);
        $this->post(route('ops.time-off.cancel', $vacation->id))->assertSessionHas('warning');
        $this->assertSame('approved', $vacation->fresh()->status);
        $sick = TimeOffRequest::where('staff_user_id', $employee->id)->where('type', 'sick')->first();
        $this->post(route('ops.time-off.cancel', $sick->id))->assertSessionHas('status');
        $this->assertSame('canceled', $sick->fresh()->status);
    }

    public function test_operations_sidebar_sections_can_be_collapsed_but_the_portal_has_no_such_buttons(): void
    {
        $this->signInStaff();
        $html = $this->get('/ops')->assertOk()->getContent();
        foreach (['overview', 'screening', 'clients-catalog', 'finance-oversight', 'administration'] as $key) {
            $this->assertStringContainsString('data-nav-section="'.$key.'" aria-expanded="true" aria-controls="nav-group-'.$key.'"', $html);
            $this->assertStringContainsString('id="nav-group-'.$key.'"', $html);
        }

        $client = ClientUser::factory()->create();
        $client->assignRole('Client Administrator');
        $this->actingAs($client, 'client')->get('/portal')->assertOk()->assertDontSee('data-nav-section', false);
    }
}
