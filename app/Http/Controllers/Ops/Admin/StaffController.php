<?php

namespace App\Http\Controllers\Ops\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\StaffUser;
use App\Services\AccountInvitations;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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

        Audit::event('user_invited', $staff, ['role' => $data['role']]);
        $result = app(AccountInvitations::class)->invite($staff, $request->user('staff'));

        return to_route('ops.staff.index')
            ->with($result['sent'] ? 'status' : 'warning', $result['sent'] ? $result['message'] : "{$staff->name} was added. ".$result['message']);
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

    public function sendReset(Request $request, StaffUser $staff): RedirectResponse
    {
        $result = app(AccountInvitations::class)->resend($staff, $request->user('staff'));

        return back()->with($result['sent'] ? 'status' : 'warning', $result['message']);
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
