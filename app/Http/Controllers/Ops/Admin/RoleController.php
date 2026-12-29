<?php

namespace App\Http\Controllers\Ops\Admin;

use App\Http\Controllers\Controller;
use App\Models\StaffUser;
use App\Models\SystemSetting;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Staff role and permission matrix. The Owner role always has every permission. */
class RoleController extends Controller
{
    public function index(): View
    {
        return view('ops.staff.roles', [
            'roles' => Role::where('guard_name', 'staff')->with('permissions')->withCount('users')->orderBy('id')->get(),
            'permissions' => Permission::where('guard_name', 'staff')->orderBy('id')->pluck('name'),
            'twoFactor' => (array) SystemSetting::get(StaffUser::TWO_FACTOR_SETTING, []),
            'customCount' => StaffUser::doesntHave('roles')->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('roles', 'name')->where('guard_name', 'staff')],
        ]);

        $role = Role::create(['name' => $data['name'], 'guard_name' => 'staff']);
        Audit::event('role_created', null, ['role' => $role->name, 'guard' => 'staff']);

        return to_route('ops.roles.index')->with('status', "Role “{$role->name}” created. Select its permissions below.");
    }

    /** Two-step login on or off per role (and for people with Custom Access). A reason is required. */
    public function twoFactor(Request $request): RedirectResponse
    {
        $roles = Role::where('guard_name', 'staff')->orderBy('id')->pluck('name')->all();
        $data = $request->validate([
            'require' => ['array'],
            'require.*' => ['boolean'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], ['reason.required' => 'Give a reason for the change. It is recorded in the audit history.']);

        $old = (array) SystemSetting::get(StaffUser::TWO_FACTOR_SETTING, []);
        $new = [];
        foreach ([...$roles, StaffUser::CUSTOM_ACCESS] as $key) {
            $new[$key] = (bool) ($data['require'][$key] ?? false);
        }
        $changes = collect($new)->filter(fn ($on, $key) => ($old[$key] ?? true) !== $on)
            ->mapWithKeys(fn ($on, $key) => [($key === StaffUser::CUSTOM_ACCESS ? 'Custom Access' : $key) => $on ? 'required' : 'not required']);
        if ($changes->isEmpty()) {
            return to_route('ops.roles.index')->withFragment('two-factor')->with('status', 'Nothing changed.');
        }

        SystemSetting::put(StaffUser::TWO_FACTOR_SETTING, $new);
        Audit::event('two_factor_policy_changed', null, $changes->all(), $data['reason']);

        return to_route('ops.roles.index')->withFragment('two-factor')->with('status', 'Two-step login saved. It applies from each person\'s next sign-in.');
    }

    public function update(Request $request): RedirectResponse
    {
        $permissions = Permission::where('guard_name', 'staff')->pluck('name')->all();
        $data = $request->validate([
            'matrix' => ['array'],
            'matrix.*' => ['array'],
            'matrix.*.*' => [Rule::in($permissions)],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $changes = [];
        foreach (Role::where('guard_name', 'staff')->where('name', '!=', 'Owner')->with('permissions')->get() as $role) {
            $old = $role->permissions->pluck('name')->sort()->values()->all();
            $new = collect($data['matrix'][$role->id] ?? [])->unique()->sort()->values()->all();

            if ($old !== $new) {
                $role->syncPermissions($new);
                $changes[$role->name] = ['removed' => array_values(array_diff($old, $new)), 'added' => array_values(array_diff($new, $old))];
            }
        }

        if ($changes) {
            Audit::event('role_permissions_changed', null, $changes, $data['reason']);
        }

        return to_route('ops.roles.index')->with('status', $changes ? 'Permissions saved for '.implode(', ', array_keys($changes)).'.' : 'No permissions changed.');
    }
}
