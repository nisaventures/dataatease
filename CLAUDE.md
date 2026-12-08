# Data At Ease Screening Platform: development guide

Laravel 13 application replacing the legacy Data At Ease `admin/` and `superadmin/` PHP panels. Read `docs/ARCHITECTURE.md` and `docs/DATABASE-DESIGN.md` before changing the data model or security code.

## Commands
- Tests: `php artisan test` (SQLite in memory; every test seeds countries and roles)
- Fresh local database with demo data: `php artisan migrate:fresh --seed`
- Code style: `vendor/bin/pint`

## Rules that must hold
- **Two areas, two guards.** Operations Console = guard `staff` (`/ops`, model `StaffUser`); Client Portal = guard `client` (`/portal`, model `ClientUser`). Never let one guard's session reach the other area. Shared auth controllers receive the area through the route default `area`.
- **Client data isolation.** Every client-facing query must be scoped to the signed-in user's `company_id`. Never load client records by a bare ID from the URL without that scope.
- **Audit everything.** Models that hold business data use the `Auditable` trait; actions without a model change use `Audit::event()`. Wrap user-initiated changes that need a reason in `Audit::withReason()`. Audit rows are immutable.
- **Secrets never in logs.** Passwords, 2FA secrets, recovery codes and national ID numbers are redacted from audit values (`$auditExclude`) and cast `encrypted` where stored.
- **Time zone.** The system runs on Atlanta time (`America/New_York`); do not hard-code UTC.
- **Clients never see ETAs**, turnaround times, days-pending counters or staff names.
- **Front end.** Plain CSS/JS in `public/assets/dae/` (no build step, deploys to cPanel). The Content Security Policy forbids inline `<script>`, inline event handlers (`onclick`) and inline `style` attributes: add behaviour in `glass.js` with `data-*` hooks and styles as classes in `glass.css`. Use the Blade components (`x-field`, `x-icon`, `x-status-badge`, `x-layouts.*`).
- **Name and language.** Write the company name as "Data At Ease" in all text (the logo artwork keeps its own lettering). Use American English spelling, grammar and punctuation (license, catalog, canceled, credit memo). Never write "background", "background check" or "background screening": the service is "Employment Screening" (also "Employment Screen", "Employment Screening Services"), always capitalized. Capitalize the first word after a "·" separator. Names inserted at the end of a sentence must not produce ".." (use `App\Support\Text::fill()` / `sentenceEnd()`).
- **Brand parity.** The look matches dataatease.com (gradient `#FF5757 → #D4418E → #9B27B0`, Inter, dark-first, `<x-brand>` logo, `dae-theme` storage key). Keep text colours at WCAG AA contrast; never use the website's dim `#4A5468` for readable text.
- **United States first** in every country list (`Country::forSelect()`).

## Layout
- `app/Support/AuthArea.php`: describes the `ops` and `portal` areas
- `app/Support/Audit.php`, `app/Models/Concerns/Auditable.php`: audit history
- `app/Services/TwoFactorService.php`: TOTP two-step login
- `config/roles.php`: roles and permissions (synced by `dae:sync-roles`)
- `resources/views/components/layouts/{ops,portal,applicant,auth}.blade.php`: the four shells
- `resources/views/ops/design-system.blade.php`: living style guide at `/ops/design-system`
