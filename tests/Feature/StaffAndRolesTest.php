<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Holiday;
use App\Models\StaffUser;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Hash;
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

    public function test_owner_adds_staff_with_a_password_and_can_set_a_new_one(): void
    {
        Notification::fake();
        $this->signInStaff();

        $this->get('/ops/staff')->assertOk()->assertSee('Add a Team Member')->assertDontSee('Send Invitation');
        $this->post('/ops/staff', ['name' => 'Kim Lee', 'email' => 'kim@dataatease.test', 'role' => 'Operations', 'password' => 'short'])->assertSessionHasErrors('password');
        $this->post('/ops/staff', ['name' => 'Kim Lee', 'email' => 'kim@dataatease.test', 'role' => 'Operations', 'password' => 'Kim-Strong-Pass-2027!'])
            ->assertRedirect()->assertSessionHas('new_password', fn ($p) => $p['password'] === 'Kim-Strong-Pass-2027!');

        $kim = StaffUser::where('email', 'kim@dataatease.test')->firstOrFail();
        $this->assertTrue($kim->hasRole('Operations'));
        $this->assertTrue(Hash::check('Kim-Strong-Pass-2027!', $kim->password));
        Notification::assertNothingSent();
        $this->assertDatabaseHas('audit_logs', ['event' => 'user_created_with_password', 'auditable_id' => $kim->id]);
        $this->assertStringNotContainsString('Kim-Strong-Pass-2027!', (string) json_encode(AuditLog::all()->toArray()));

        // Left empty: a strong password is made and shown once.
        $this->post('/ops/staff', ['name' => 'Pat Doe', 'email' => 'pat@dataatease.test', 'role' => 'Billing'])
            ->assertSessionHas('new_password', fn ($p) => strlen($p['password']) >= 16);

        // Set a new password on the staff page (reason required); no reset link any more.
        $this->get("/ops/staff/{$kim->id}")->assertOk()->assertSee('Set Password')->assertDontSee('Send Password Reset Link');
        $this->put("/ops/staff/{$kim->id}/password", ['new_password' => 'Another-Pass-2027!'])->assertSessionHasErrors('password_reason');
        $this->put("/ops/staff/{$kim->id}/password", ['new_password' => 'Another-Pass-2027!', 'password_reason' => 'Forgot it'])
            ->assertRedirect("/ops/staff/{$kim->id}")->assertSessionHas('new_password');
        $this->assertTrue(Hash::check('Another-Pass-2027!', $kim->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['event' => 'password_set_by_staff', 'auditable_id' => $kim->id, 'reason' => 'Forgot it']);
        $this->post("/ops/staff/{$kim->id}/password-reset")->assertNotFound(); // the reset-link button is gone
        Notification::assertNothingSent();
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

    public function test_every_menu_item_has_its_own_permission_and_people_can_have_custom_access(): void
    {
        $owner = $this->signInStaff();
        $ops = StaffUser::factory()->withTwoFactor('JBSWY3DPEHPK3PXP')->create(['name' => 'Opal Operations']);
        $ops->assignRole('Operations');

        // The role table lists the new permissions under the sidebar headings.
        $this->get('/ops/roles')->assertOk()->assertSee('Clients &amp; Catalog', false)
            ->assertSee('Manage candidate and reporting templates')->assertSee('View the design system')->assertSee('Edit system emails');

        // Operations by default: no Templates, Design System, System Emails or Data Migration.
        $this->app['auth']->forgetGuards();
        $this->actingAs($ops, 'staff');
        foreach (['/ops/verification-templates', '/ops/design-system', '/ops/templates', '/ops/migration', '/ops/insights/staff'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get('/ops')->assertDontSee('Design System')->assertDontSee('System Emails');

        // The Owner gives this one person Templates and the Design System on top of the role.
        $this->app['auth']->forgetGuards();
        $this->actingAs($owner, 'staff');
        $this->get("/ops/staff/{$ops->id}")->assertOk()->assertSee('What This Person Can Do')->assertSee('Custom Access (choose below)');
        $base = ['name' => $ops->name, 'email' => $ops->email, 'is_active' => 1, 'access_form' => 1, 'reason' => 'Covers templates this month'];
        $this->put("/ops/staff/{$ops->id}", $base + ['role' => 'Operations', 'permissions' => ['cases.view', 'templates.manage', 'design-system.view']])->assertRedirect();
        $ops = $ops->fresh();
        $this->assertSame(['design-system.view', 'templates.manage'], $ops->getDirectPermissions()->pluck('name')->sort()->values()->all()); // the role's own are not copied
        $this->assertSame('Operations + 2 extra', $ops->accessLabel());
        $this->assertDatabaseHas('audit_logs', ['event' => 'permissions_changed', 'auditable_id' => $ops->id]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($ops, 'staff');
        $this->get('/ops/verification-templates')->assertOk();
        $this->get('/ops/design-system')->assertOk();

        // Custom Access: exactly what is ticked, less than the Operations role.
        $this->app['auth']->forgetGuards();
        $this->actingAs($owner, 'staff');
        $this->put("/ops/staff/{$ops->id}", $base + ['role' => 'custom', 'permissions' => ['cases.view']])->assertRedirect();
        $ops = $ops->fresh();
        $this->assertSame([], $ops->getRoleNames()->all());
        $this->assertSame('Custom Access', $ops->accessLabel());
        $this->assertTrue($ops->can('cases.view'));
        $this->assertFalse($ops->can('cases.manage'));
        $this->get('/ops/staff')->assertSee('Custom Access');
    }

    public function test_two_step_column_says_not_required_when_the_role_has_it_off(): void
    {
        $this->signInStaff();
        $off = StaffUser::factory()->create(['name' => 'Dharam Patel', 'two_factor_confirmed_at' => null, 'last_login_at' => now()]);
        $off->assignRole('Operations');
        $new = StaffUser::factory()->create(['name' => 'New Biller', 'two_factor_confirmed_at' => null, 'last_login_at' => null]);
        $new->assignRole('Billing');
        $later = StaffUser::factory()->create(['name' => 'Later Biller', 'two_factor_confirmed_at' => null, 'last_login_at' => now()]);
        $later->assignRole('Billing');
        SystemSetting::put(StaffUser::TWO_FACTOR_SETTING, ['Operations' => false]);

        $rows = collect(explode('<tr>', $this->get('/ops/staff')->assertOk()->getContent()));
        $cell = fn ($name) => $rows->first(fn ($r) => str_contains($r, $name));
        $this->assertStringContainsString('Not required', $cell('Dharam Patel'));
        $this->assertStringContainsString('Pending first sign-in', $cell('New Biller'));
        $this->assertStringContainsString('Pending next sign-in', $cell('Later Biller'));
        $this->assertStringContainsString('Set up', $rows->first(fn ($r) => str_contains($r, '>You<')));
    }
}
