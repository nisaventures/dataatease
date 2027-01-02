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

    /* Plain-language labels shown in the role matrix. */
    'labels' => [
        'cases.view' => 'View cases', 'cases.manage' => 'Work on cases', 'cases.reopen' => 'Reopen searches and cases',
        'results.enter' => 'Enter findings', 'results.edit' => 'Edit completed findings', 'results.delete' => 'Delete findings',
        'applicants.edit' => 'Edit applicant information', 'reports.upload' => 'Upload report PDFs',
        'clients.view' => 'View clients', 'clients.manage' => 'Manage clients and their users', 'clients.impersonate-view' => 'View as client', 'clients.sign-in-as' => 'Sign in as a client user',
        'products.manage' => 'Manage product catalog', 'forms.manage' => 'Manage forms and consent texts',
        'billing.view' => 'View billing', 'billing.manage' => 'Manage invoices', 'pricing.manage' => 'Change prices and fees',
        'audit.view' => 'View audit history and Activity Explorer', 'insights.view' => 'View management insights', 'sales.manage' => 'Track sales outreach', 'staff.manage' => 'Manage staff and roles', 'settings.manage' => 'System settings, email setup and holidays',
        'templates.manage' => 'Manage candidate and reporting templates', 'staff-quality.view' => 'View staff quality', 'time-off.review' => 'Approve or reject time off',
        'chat.use' => 'Use Team Chat', 'emails.manage' => 'Edit system emails', 'migration.manage' => 'Run the data migration', 'design-system.view' => 'View the design system',
        'orders.view' => 'View orders', 'orders.create' => 'Place orders', 'orders.edit-requested' => 'Edit orders while Requested',
        'reports.download' => 'Download reports', 'invoices.view' => 'View invoices', 'packages.manage' => 'Manage packages', 'users.manage' => 'View the team list', 'company.edit' => 'Edit company details',
    ],

    'staff' => [
        'permissions' => [
            'cases.view', 'cases.manage', 'cases.reopen',
            'results.enter', 'results.edit', 'results.delete',
            'applicants.edit', 'reports.upload',
            'clients.view', 'clients.manage', 'clients.impersonate-view', 'clients.sign-in-as',
            'products.manage', 'forms.manage',
            'billing.view', 'billing.manage', 'pricing.manage',
            'audit.view', 'insights.view', 'staff.manage', 'settings.manage',
            // Round 21: one permission per menu item that shared one before.
            'templates.manage', 'staff-quality.view', 'time-off.review', 'emails.manage', 'migration.manage', 'design-system.view',
            'chat.use', // round 22
            'sales.manage', // round 26
        ],

        /* The permission table on Staff & Roles and on each staff member, in sidebar order. */
        'groups' => [
            'Team' => ['chat.use'],
            'Screening' => ['cases.view', 'cases.manage', 'cases.reopen', 'results.enter', 'results.edit', 'results.delete', 'applicants.edit', 'reports.upload'],
            'Clients & Catalog' => ['clients.view', 'clients.manage', 'clients.impersonate-view', 'clients.sign-in-as', 'products.manage', 'templates.manage', 'forms.manage'],
            'Finance & Oversight' => ['billing.view', 'billing.manage', 'pricing.manage', 'sales.manage', 'insights.view', 'staff-quality.view', 'time-off.review', 'audit.view'],
            'Administration' => ['staff.manage', 'settings.manage', 'emails.manage', 'migration.manage', 'design-system.view'],
        ],

        'roles' => [
            // Full rights to everything (also granted via Gate::before).
            'Owner' => ['*'],

            'Operations' => [
                'chat.use', 'cases.view', 'cases.manage', 'cases.reopen',
                'results.enter', 'results.edit', 'results.delete',
                'applicants.edit', 'reports.upload', 'clients.view', 'audit.view',
            ],

            'Billing' => [
                'chat.use', 'cases.view', 'clients.view', 'billing.view', 'billing.manage', 'pricing.manage',
            ],

            'Read-only' => [
                'chat.use', 'cases.view', 'clients.view', 'billing.view', 'audit.view',
            ],
        ],
    ],

    'client' => [
        'permissions' => [
            'orders.view', 'orders.create', 'orders.edit-requested',
            'reports.download', 'invoices.view', 'users.manage', 'company.edit', 'packages.manage',
        ],

        'roles' => [
            'Client Administrator' => ['*'],

            'Client Manager' => [
                'orders.view', 'orders.create', 'orders.edit-requested', 'reports.download',
            ],
        ],
    ],

];
