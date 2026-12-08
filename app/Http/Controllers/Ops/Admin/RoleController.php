<?php

namespace App\Http\Controllers\Ops\Admin;

use App\Http\Controllers\Controller;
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
