<?php

/*
|--------------------------------------------------------------------------
| Roles and permissions
|--------------------------------------------------------------------------
|
| Source of truth for roles and permissions. `php artisan dae:sync-roles`
| (also run by the seeder) creates anything missing. Roles remain editable
| later in the Operations Console without code changes.
|
| Staff ("Super Admin"): every staff user may start with full rights
| (Owner). The other roles allow access to be narrowed later (OP-22).
|
*/

return [

    'staff' => [
        'permissions' => [
            'cases.view', 'cases.manage', 'cases.reopen',
            'results.enter', 'results.edit', 'results.delete',
            'applicants.edit', 'reports.upload',
            'clients.view', 'clients.manage', 'clients.impersonate-view',
            'products.manage', 'forms.manage',
            'billing.view', 'billing.manage', 'pricing.manage',
            'audit.view', 'staff.manage', 'settings.manage',
        ],

        'roles' => [
            // Full rights to everything (also granted via Gate::before).
            'Owner' => ['*'],

            'Operations' => [
                'cases.view', 'cases.manage', 'cases.reopen',
                'results.enter', 'results.edit', 'results.delete',
                'applicants.edit', 'reports.upload', 'clients.view', 'audit.view',
            ],

            'Billing' => [
                'cases.view', 'clients.view', 'billing.view', 'billing.manage', 'pricing.manage',
            ],

            'Read-only' => [
                'cases.view', 'clients.view', 'billing.view', 'audit.view',
            ],
        ],
    ],

    'client' => [
        'permissions' => [
            'orders.view', 'orders.create', 'orders.edit-requested',
            'reports.download', 'invoices.view', 'users.manage', 'company.edit',
        ],

        'roles' => [
            'Client Administrator' => ['*'],

            'Client Manager' => [
                'orders.view', 'orders.create', 'orders.edit-requested', 'reports.download',
            ],
        ],
    ],

];
