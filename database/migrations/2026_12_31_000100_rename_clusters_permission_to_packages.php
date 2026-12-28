<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/** "Clusters" are now called "Packages": the client permission is renamed, keeping every role that has it. */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('permissions')->where('name', 'packages.manage')->where('guard_name', 'client')->doesntExist()) {
            DB::table('permissions')->where('name', 'clusters.manage')->where('guard_name', 'client')->update(['name' => 'packages.manage']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', 'packages.manage')->where('guard_name', 'client')->update(['name' => 'clusters.manage']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
