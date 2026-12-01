<?php

namespace App\Http\Controllers\Ops\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\StaffUser;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

/** Data@Ease staff accounts. Every staff account must use two-step login. */
class StaffController extends Controller
{
    public function index(): View
    {
        return view('ops.staff.index', [
            'staff' => StaffUser::with('roles')->orderByDesc('is_active')->orderBy('name')->get(),
            'roles' => $this->roles(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('staff_users', 'email')],
            'phone' => ['nullable', 'string', 'max:40'],
            'role' => ['required', Rule::in($this->roles())],
        ]);

        $staff = StaffUser::create([
            'name' => $data['name'],
            'email' => mb_strtolower($data['email']),
            'phone' => $data['phone'] ?? null,
            'password' => Str::password(40),
            'is_active' => true,
        ]);
        $staff->assignRole($data['role']);

        Password::broker('staff_users')->sendResetLink(['email' => $staff->email]);
        Audit::event('user_invited', $staff, ['role' => $data['role']]);

        return to_route('ops.staff.index')->with('status', "Invitation sent to {$staff->email}. They set a password and two-step login on first sign-in.");
    }

    public function edit(StaffUser $staff): View
    {
        return view('ops.staff.edit', [
            'member' => $staff->load('roles'),
            'roles' => $this->roles(),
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
            'role' => ['required', Rule::in($this->roles())],
            'is_active' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $me = $request->user('staff');
        if ($staff->is($me) && (! $data['is_active'] || $data['role'] !== 'Owner' && $me->hasRole('Owner'))) {
            return back()->withErrors(['role' => 'You cannot deactivate yourself or remove your own Owner role.'])->withInput();
        }
        if ($staff->hasRole('Owner') && ($data['role'] !== 'Owner' || ! $data['is_active']) && $this->activeOwners() <= 1) {
            return back()->withErrors(['role' => 'There must always be at least one active Owner.'])->withInput();
        }

        Audit::withReason($data['reason'], function () use ($staff, $data) {
            $staff->update([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
                'is_active' => $data['is_active'],
            ]);

            if (! $staff->hasRole($data['role'])) {
                $old = $staff->getRoleNames()->all();
                $staff->syncRoles([$data['role']]);
                Audit::event('role_changed', $staff, ['from' => $old, 'to' => [$data['role']]]);
            }
        });

        return to_route('ops.staff.edit', $staff)->with('status', "{$staff->name} saved.");
    }

    public function sendReset(StaffUser $staff): RedirectResponse
    {
        Password::broker('staff_users')->sendResetLink(['email' => $staff->email]);
        Audit::event('password_reset_sent', $staff);

        return back()->with('status', "Password reset link sent to {$staff->email}.");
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

        return back()->with('status', "Two-step login reset for {$staff->name}. They must set it up again at next sign-in.");
    }

    /** @return list<string> */
    private function roles(): array
    {
        return Role::where('guard_name', 'staff')->orderBy('id')->pluck('name')->all();
    }

    private function activeOwners(): int
    {
        return StaffUser::role('Owner', 'staff')->where('is_active', true)->count();
    }
}
