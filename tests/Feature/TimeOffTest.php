<?php

namespace Tests\Feature;

use App\Models\TimeOffRequest;
use App\Notifications\PlatformNotification;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TimeOffTest extends TestCase
{
    public function test_staff_request_time_off_and_the_owner_reviews_it(): void
    {
        Notification::fake();
        $owner = $this->signInStaff();
        $employee = $this->signInStaff('Operations');

        // Mon 2027-01-04 to Fri 2027-01-08: 5 working days. A weekend-only range needs no time off.
        $this->post('/ops/time-off', ['type' => 'vacation', 'start_date' => '01/09/2027', 'end_date' => '01/10/2027', 'duration' => 'full_day'])->assertSessionHasErrors('start_date');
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

    public function test_holidays_and_email_are_not_in_the_sidebar(): void
    {
        $this->signInStaff();
        $this->get('/ops')->assertOk()->assertDontSee('>Holidays<', false)->assertDontSee('href="'.route('ops.email.index').'" class="nav-link"', false)->assertSee('Staff Quality');
    }
}
