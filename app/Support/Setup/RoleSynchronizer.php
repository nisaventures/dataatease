<?php

namespace App\Support\Setup;

use Illuminate\Support\Arr;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates the roles and permissions defined in config/roles.php.
 * New roles get their configured permissions. Existing roles are left as
 * edited in the Operations Console (Staff & roles), except full-rights
 * roles ('*'), which always receive every permission.
 */
class RoleSynchronizer
{
    /** @return array{roles: int, permissions: int} */
    public function sync(): array
    {
        $created = ['roles' => 0, 'permissions' => 0];

        foreach (Arr::only(config('roles'), ['staff', 'client']) as $guard => $definition) {
            foreach ($definition['permissions'] as $name) {
                $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => $guard]);
                $created['permissions'] += (int) $permission->wasRecentlyCreated;
            }

            foreach ($definition['roles'] as $roleName => $permissions) {
                $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => $guard]);
                $created['roles'] += (int) $role->wasRecentlyCreated;

                if ($permissions === ['*']) {
                    $role->givePermissionTo($definition['permissions']);
                } elseif ($role->wasRecentlyCreated) {
                    $role->givePermissionTo($permissions);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $created;
    }
}
