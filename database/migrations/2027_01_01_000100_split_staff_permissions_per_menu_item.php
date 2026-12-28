<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * One permission per Operations Console menu item that shared one before. Each new
 * permission goes to the roles (and people) that had the permission it splits from,
 * so nobody loses access. Design System was open to all staff and is now Owner-only.
 */
return new class extends Migration
{
    /** new permission => the permission it splits from (null: Owner only) */
    private const SPLITS = [
        'templates.manage' => 'products.manage',
        'staff-quality.view' => 'insights.view',
        'time-off.review' => 'staff.manage',
        'emails.manage' => 'settings.manage',
        'migration.manage' => 'settings.manage',
        'design-system.view' => null,
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::SPLITS as $name => $from) {
            if (DB::table('permissions')->where('name', $name)->where('guard_name', 'staff')->doesntExist()) {
                DB::table('permissions')->insert(['name' => $name, 'guard_name' => 'staff', 'created_at' => $now, 'updated_at' => $now]);
            }
            $id = DB::table('permissions')->where('name', $name)->where('guard_name', 'staff')->value('id');
            $fromId = $from ? DB::table('permissions')->where('name', $from)->where('guard_name', 'staff')->value('id') : null;
            if (! $fromId) {
                continue;
            }
            foreach (DB::table('role_has_permissions')->where('permission_id', $fromId)->pluck('role_id') as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $id, 'role_id' => $roleId]);
            }
            foreach (DB::table('model_has_permissions')->where('permission_id', $fromId)->get() as $row) {
                DB::table('model_has_permissions')->insertOrIgnore(['permission_id' => $id, 'model_type' => $row->model_type, 'model_id' => $row->model_id]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('name', array_keys(self::SPLITS))->where('guard_name', 'staff')->pluck('id');
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
