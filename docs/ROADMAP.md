# Build roadmap

Each part is built on its own branch (`part-N-name`), reviewed and approved by Data@Ease, then merged to `main` before the next part starts. Requirement IDs refer to the *Business & Functional Requirements* document (v1.9).

| Part | Scope | Key requirements |
|---|---|---|
| **1. Foundation** ✅ | Laravel project and environment configuration; core database; staff and client accounts on separate guards; sign-in with two-step login (mandatory for staff) and recovery codes; password reset; roles and permissions; append-only audit history; security headers; Liquid Glass design system; Operations, Client Portal, Applicant and sign-in layouts; tests | Security & compliance, OP-22, OP-23, AX-13, design standards |
| **2. Configuration Studio** ✅ | Client management (Client Settings workspace, "View as client"), client users, staff and roles, product catalogue (requirements, result forms, consents), applicant form builder with versioned templates and consent texts, price lists, bundles, holiday calendar | OP-19–OP-22, 9.1, 9.2, BL-01, BL-12 |
| **3. Applicant experience** | Secure expiring invitations, dynamic form from template + products, consent and e-signature, signed release for on-behalf entry, uploads, address autocomplete (Geoapify) and ZIP lookup, employment form rules, save and resume | AX-01–AX-14, CP-05a/b |
| **4. Client Portal** | New order, bulk upload, edit while Requested, order tracking with completed results, downloads, team management, company profile | CP-01–CP-16 |
| **5. Operations Console** | Work queues, assignment, case workspace, result entry with two save actions, verifications, corrections and reopening, add or remove searches, business-day counter, staff attribution, notes and messages | OP-01–OP-18, OP-14a, OP-23a |
| **6. Reports** | Report design (sample for approval first), automatic per-search and full PDFs, manual upload backup, secure downloads | RP-01–RP-08 |
| **7. Notifications** | Email templates, per-client settings, reopen notifications, reminders | Section 12 |
| **8. Billing** | Invoices, re-invoicing reopened work, quantity and price overrides, third-party fees, payments, client invoice view | BL-01–BL-13 |
| **9. Dashboards & Activity Explorer** | Management and staff quality views, audit search and export | OP-23b/c, Section 13 |
| **10. Data migration** | Import of legacy clients, users, applicants, orders, results and documents with reconciliation reports | Section 17 |
| **11. Hardening & launch** | Penetration test fixes, performance, backups, deployment, training material | Section 16 |

## Part 2 – what was delivered

- **Clients** (`/ops/clients`): list and search; Client Settings workspace with Profile, Users (invite by reset link, user limit, role, deactivate, reset two-step login with reason), Bundles, Pricing (client prices with mandatory reason), Settings (status, user limit, two-step login, notifications, mandatory reason) and Activity; read-only **View as client** preview that never signs in as a client.
- **Staff & roles** (`/ops/staff`, `/ops/roles`): invite staff by reset link, edit with mandatory reason, reset two-step login, role permission matrix (Owner locked, at least one active Owner always kept), add roles. UI edits survive `dae:sync-roles`.
- **Holidays** (`/ops/holidays`): yearly calendar, add a day, add US federal holidays (observed dates) for any year.
- **Products** (`/ops/products`): 67 legacy searches seeded (`legacy_id` = old `product_id`); draft → active → retired (never deleted); applicant information requirements; result form builder (yes/no, text, long text, date, choice list, number; record-found flag); consents; standard price with mandatory reason; history.
- **Form builder** (`/ops/forms`): templates per country, state or client; copy from another template; page editor with reorder, state-specific pages and “applicant only” flag; publishing freezes the pages and consent wording into an immutable version.
- **Consent texts** (`/ops/consents`): versioned wording; starting texts are marked as drafts to be replaced with counsel-approved wording.

Not yet used by the rest of the system (arrives later): the applicant form renders templates in Part 3; orders use products, bundles and prices in Part 4; the business-day counter uses holidays in Part 5.
