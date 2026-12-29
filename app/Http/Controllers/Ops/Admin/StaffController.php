<?php

namespace App\Http\Controllers\Ops\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Ops\Clients\ClientUserController;
use App\Models\AuditLog;
use App\Models\StaffUser;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

/** Data At Ease staff accounts. Every staff account must use two-step login. */
class StaffController extends Controller
{
    public function index(): View
    {
        return view('ops.staff.index', [
            'staff' => StaffUser::with('roles', 'permissions')->orderByDesc('is_active')->orderBy('name')->get(),
            'roles' => $this->roles(),
        ]);
    }

    /**
     * Add a staff member with a password the Owner types (or one generated when left empty),
     * shown once to pass on (round 25). No email is sent. Their authenticator app is set up
     * at the first sign-in when their role requires two-step login.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('staff_users', 'email')],
            'phone' => ['nullable', 'string', 'max:40'],
            'role' => ['required', Rule::in($this->roles())],
            'password' => ['nullable', 'string', PasswordRule::defaults()],
        ]);
        $password = ($data['password'] ?? '') !== '' ? $data['password'] : ClientUserController::generatePassword();

        $staff = StaffUser::create([
            'name' => $data['name'],
            'email' => mb_strtolower($data['email']),
            'phone' => $data['phone'] ?? null,
            'password' => $password,
            'is_active' => true,
        ]);
        $staff->forceFill(['password_changed_at' => now()])->save();
        $staff->assignRole($data['role']);
        // The password is shown once to the Owner; it never reaches the audit history or an email.
        Audit::event('user_created_with_password', $staff, ['role' => $data['role']]);

        return to_route('ops.staff.edit', $staff)
            ->with('status', "{$staff->name} was added. No email was sent.")
            ->with('new_password', ['user' => $staff->name, 'email' => $staff->email, 'password' => $password]);
    }

    /** Set a new password for a staff member (typed, or generated when left empty) and show it once. A reason is required. */
    public function setPassword(Request $request, StaffUser $staff): RedirectResponse
    {
        $data = $request->validate([
            'new_password' => ['nullable', 'string', PasswordRule::defaults()],
            'password_reason' => ['required', 'string', 'min:5', 'max:500'],
        ], ['password_reason.required' => 'Give a reason (at least 5 characters).', 'password_reason.min' => 'Give a reason (at least 5 characters).']);
        $password = ($data['new_password'] ?? '') !== '' ? $data['new_password'] : ClientUserController::generatePassword();

        Audit::withReason($data['password_reason'], function () use ($staff, $password) {
            $staff->forceFill(['password' => Hash::make($password), 'password_changed_at' => now(), 'remember_token' => Str::random(60)])->save();
            Audit::event('password_set_by_staff', $staff);
        });

        return to_route('ops.staff.edit', $staff)
            ->with('status', "New password set for {$staff->name}.")
            ->with('new_password', ['user' => $staff->name, 'email' => $staff->email, 'password' => $password]);
    }

    public function edit(StaffUser $staff): View
    {
        return view('ops.staff.edit', [
            'member' => $staff->load('roles', 'permissions'),
            'roles' => $this->roles(),
            'rolePermissions' => Role::where('guard_name', 'staff')->with('permissions')->get()
                ->mapWithKeys(fn ($r) => [$r->name => $r->name === 'Owner' ? ['*'] : $r->permissions->pluck('name')->all()]),
            'logs' => AuditLog::where(fn ($q) => $q->where('actor_type', 'staff')->where('actor_id', $staff->id))
                ->orWhere(fn ($q) => $q->where('auditable_type', 'staff_user')->where('auditable_id', $staff->id))
                ->latest('id')->limit(25)->get(),
        ]);
    }

    public function update(Request $request, StaffUser $staff): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('staff_users', 'email')->ignore($staff->id)],
            'phone' => ['nullable', 'string', 'max:40'],
            'role' => ['required', Rule::in([...$this->roles(), self::CUSTOM])],
            'is_active' => ['required', 'boolean'],
            'permissions' => ['array'],
            'permissions.*' => [Rule::in(config('roles.staff.permissions'))],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $me = $request->user('staff');
        if ($staff->is($me) && (! $data['is_active'] || $data['role'] !== 'Owner' && $me->hasRole('Owner'))) {
            return back()->withErrors(['role' => 'You cannot deactivate yourself or remove your own Owner role.'])->withInput();
        }
        if ($staff->hasRole('Owner') && ($data['role'] !== 'Owner' || ! $data['is_active']) && $this->activeOwners() <= 1) {
            return back()->withErrors(['role' => 'There must always be at least one active Owner.'])->withInput();
        }

        Audit::withReason($data['reason'], function () use ($staff, $data, $request) {
            $staff->update([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
                'is_active' => $data['is_active'],
            ]);

            $oldRoles = $staff->getRoleNames()->all();
            $newRoles = $data['role'] === self::CUSTOM ? [] : [$data['role']];
            if ($oldRoles !== $newRoles) {
                $staff->syncRoles($newRoles);
                Audit::event('role_changed', $staff, ['from' => $oldRoles ?: ['Custom Access'], 'to' => $newRoles ?: ['Custom Access']]);
            }

            // Permissions for this person on top of the role (or all of them with Custom Access).
            // The form sends nothing for an Owner, who has every permission.
            if ($request->has('access_form') && $data['role'] !== 'Owner') {
                $fromRole = $newRoles ? Role::findByName($newRoles[0], 'staff')->permissions->pluck('name')->all() : [];
                $direct = collect($data['permissions'] ?? [])->diff($fromRole)->unique()->sort()->values()->all();
                $old = $staff->getDirectPermissions()->pluck('name')->sort()->values()->all();
                if ($old !== $direct) {
                    $staff->syncPermissions($direct);
                    Audit::event('permissions_changed', $staff, ['removed' => array_values(array_diff($old, $direct)), 'added' => array_values(array_diff($direct, $old))]);
                }
            } elseif ($data['role'] === 'Owner' && $staff->getDirectPermissions()->isNotEmpty()) {
                $staff->syncPermissions([]);
            }
        });

        return to_route('ops.staff.edit', $staff)->with('status', "{$staff->name} saved.");
    }

    public function resetTwoFactor(Request $request, StaffUser $staff): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];

        if ($staff->is($request->user('staff'))) {
            return back()->withErrors(['reason' => 'Ask another Owner to reset your own two-step login.']);
        }

        Audit::withReason($reason, function () use ($staff) {
            $staff->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
            Audit::event('two_factor_reset', $staff);
        });

        return back()->with('status', "Two-step login reset for {$staff->name}. They must set it up again the next time they sign in.");
    }

    /** @return list<string> */
    /** The "role" value for a person with their own set of permissions and no role. */
    public const CUSTOM = 'custom';

    private function roles(): array
    {
        return Role::where('guard_name', 'staff')->orderBy('id')->pluck('name')->all();
    }

    private function activeOwners(): int
    {
        return StaffUser::role('Owner', 'staff')->where('is_active', true)->count();
    }
}
