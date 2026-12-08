# Data At Ease Screening Platform

The next-generation employment screening and background-verification platform for Data At Ease. It replaces the legacy `admin/` and `superadmin/` PHP applications.

| Area | URL | Users |
|---|---|---|
| **Operations Console** | `/ops` | Data At Ease staff ("Super Admin"). Two-step login is mandatory. |
| **Client Portal** | `/portal` | Client company users. Each sees only their own company's data. |
| **Applicant form** | `/apply/...` (Part 3) | Applicants, via a secure link. |

Built with **Laravel 13** (PHP 8.3+), MySQL/MariaDB, and an original framework-free **Liquid Glass** design system (no Node build step, so it deploys to cPanel as-is). System time zone: **Atlanta, USA (`America/New_York`)**.

## Build plan

The platform is delivered in parts. Each part is reviewed and approved before the next starts. See [`docs/ROADMAP.md`](docs/ROADMAP.md).

| Part | Status |
|---|---|
| 1. Foundation: accounts, sign-in with two-step login, roles, audit history, design system, layouts | **This branch** |
| 2. Configuration Studio: clients, staff, products, form builder, price lists | Next |
| 3. Applicant experience | |
| 4. Client Portal | |
| 5. Operations Console | |
| 6. Reports (PDF) | |
| 7. Notifications | |
| 8. Billing | |
| 9. Dashboards and Activity Explorer | |
| 10. Data migration from the legacy system | |
| 11. Hardening and launch | |

## Local setup

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed      # SQLite by default; also seeds demo accounts in local
php artisan serve
```

Demo accounts (local only, created by `DemoSeeder`):

| Area | Email | Password |
|---|---|---|
| Operations Console | `owner@dataatease.test` (Owner) | `Demo-Password-2026!` |
| Operations Console | `ops@dataatease.test` (Operations) | `Demo-Password-2026!` |
| Client Portal | `admin@sampleclient.test` | `Demo-Password-2026!` |

Staff are asked to set up two-step login with an authenticator app at first sign-in.

## Useful commands

```bash
php artisan test                                  # run the automated tests
php artisan dae:create-staff you@company.com      # create the first Owner on a new server
php artisan dae:sync-roles                        # add roles/permissions defined in config/roles.php
```

## Documentation

- [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md): how the application is organised and the security model
- [`docs/DATABASE-DESIGN.md`](docs/DATABASE-DESIGN.md): the new data model for every part
- [`docs/DESIGN-SYSTEM.md`](docs/DESIGN-SYSTEM.md): Liquid Glass tokens and components
- [`docs/DEPLOYMENT-CPANEL.md`](docs/DEPLOYMENT-CPANEL.md): deploying to cPanel hosting
- [`docs/ROADMAP.md`](docs/ROADMAP.md): the build plan, part by part
