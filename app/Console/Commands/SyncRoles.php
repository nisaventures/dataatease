<?php

namespace App\Console\Commands;

use App\Support\Setup\RoleSynchronizer;
use Illuminate\Console\Command;

class SyncRoles extends Command
{
    protected $signature = 'dae:sync-roles';

    protected $description = 'Create any roles and permissions defined in config/roles.php that are missing';

    public function handle(RoleSynchronizer $roles): int
    {
        $created = $roles->sync();

        $this->info("Roles and permissions are up to date ({$created['roles']} roles and {$created['permissions']} permissions added).");

        return self::SUCCESS;
    }
}
