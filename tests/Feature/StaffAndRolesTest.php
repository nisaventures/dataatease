<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Holiday;
use App\Models\StaffUser;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffAndRolesTest extends TestCase
{
    public function test_only_staff_managers_reach_staff_pages(): void
    {
        $this->signInStaff('Operations');

        $this->get('/ops/staff')->assertForbidden();
        $this->get('/ops/roles')->assertForbidden();
        $this->get('/ops/holidays')->assertForbidden();
    }

    public function test_owner_invites_staff_by_reset_link(): void
    {
        Notification::fake();
        $this->signInStaff();

        $this->get('/ops/staff')->assertOk();
        $this->post('/ops/staff', ['name' => 'Kim Lee', 'email' => 'kim@dataatease.test', 'role' => 'Operations'])->assertRedirect();

        $kim = StaffUser::where('email', 'kim@dataatease.test')->firstOrFail();
        $this->assertTrue($kim->hasRole('Operations'));
        Notification::assertSentTo($kim, ResetPassword::class);
        $this->get("/ops/staff/{$kim->id}")->assertOk();
    }

    public function test_last_owner_cannot_be_demoted_or_deactivated(): void
    {
        $me = $this->signInStaff();

        $this->put("/ops/staff/{$me->id}", ['name' => $me->name, 'email' => $me->email, 'role' => 'Operations', 'is_active' => 1, 'reason' => 'Testing'])
            ->assertSessionHasErrors('role');
        $this->assertTrue($me->fresh()->hasRole('Owner'));
    }

    public function test_staff_changes_require_a_reason(): void
    {
        $this->signInStaff();
        $other = StaffUser::factory()->create();
        $other->assignRole('Operations');

        $this->put("/ops/staff/{$other->id}", ['name' => $other->name, 'email' => $other->email, 'role' => 'Billing', 'is_active' => 1])
            ->assertSessionHasErrors('reason');
        $this->put("/ops/staff/{$other->id}", ['name' => $other->name, 'email' => $other->email, 'role' => 'Billing', 'is_active' => 0, 'reason' => 'Moved to finance'])
            ->assertRedirect();

        $other->refresh();
        $this->assertTrue($other->hasRole('Billing'));
        $this->assertFalse($other->is_active);
        $this->assertSame('Moved to finance', AuditLog::where('event', 'role_changed')->latest('id')->value('reason'));
    }

    public function test_role_matrix_updates_permissions_but_never_owner(): void
    {
        $this->signInStaff();
        $ops = Role::findByName('Operations', 'staff');
        $owner = Role::findByName('Owner', 'staff');

        $this->get('/ops/roles')->assertOk();
        $this->put('/ops/roles', [
            'matrix' => [$ops->id => ['cases.view'], $owner->id => []],
            'reason' => 'Narrow access for new joiners',
        ])->assertRedirect();

        $this->assertSame(['cases.view'], $ops->fresh()->permissions->pluck('name')->all());
        $this->assertTrue($owner->fresh()->hasPermissionTo('staff.manage'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'role_permissions_changed', 'reason' => 'Narrow access for new joiners']);

        // Role edits survive a re-sync of the configured roles.
        $this->artisan('dae:sync-roles')->assertSuccessful();
        $this->assertSame(['cases.view'], $ops->fresh()->permissions->pluck('name')->all());
    }

    public function test_holidays_can_be_added_and_federal_holidays_generated(): void
    {
        $this->signInStaff();

        $this->post('/ops/holidays/federal', ['year' => 2028])->assertRedirect();
        // 1 January 2028 is a Saturday, so New Year's Day is observed on Friday 31 December 2027.
        $this->assertSame(10, Holiday::whereYear('date', 2028)->count());
        $this->assertSame("New Year's Day", Holiday::whereDate('date', '2027-12-31')->value('name'));
        $this->assertSame('Independence Day', Holiday::whereDate('date', '2028-07-04')->value('name'));

        $this->post('/ops/holidays', ['date' => '2028-12-26', 'name' => 'Office closure'])->assertRedirect();
        $this->post('/ops/holidays', ['date' => '2028-12-26', 'name' => 'Duplicate'])->assertSessionHasErrors('date');
        $this->get('/ops/holidays?year=2028')->assertOk()->assertSee('Office closure');
    }
}
