<?php

namespace App\Support\Setup;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates the roles and permissions defined in config/roles.php.
 * Existing roles keep any extra permissions granted later through the UI;
 * this only adds what is missing.
 */
class RoleSynchronizer
{
    /** @return array{roles: int, permissions: int} */
    public function sync(): array
    {
        $created = ['roles' => 0, 'permissions' => 0];

        foreach (config('roles') as $guard => $definition) {
            foreach ($definition['permissions'] as $name) {
                $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => $guard]);
                $created['permissions'] += (int) $permission->wasRecentlyCreated;
            }

            foreach ($definition['roles'] as $roleName => $permissions) {
                $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => $guard]);
                $created['roles'] += (int) $role->wasRecentlyCreated;

                $role->givePermissionTo($permissions === ['*'] ? $definition['permissions'] : $permissions);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $created;
    }
}
