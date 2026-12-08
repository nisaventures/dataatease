# Build roadmap

Each part is built on its own branch (`part-N-name`), reviewed and approved by Data At Ease, then merged to `main` before the next part starts. Requirement IDs refer to the *Business & Functional Requirements* document (v1.9).

| Part | Scope | Key requirements |
|---|---|---|
| **1. Foundation** ✅ | Laravel project and environment configuration; core database; staff and client accounts on separate guards; sign-in with two-step login (mandatory for staff) and recovery codes; password reset; roles and permissions; append-only audit history; security headers; Liquid Glass design system; Operations, Client Portal, Applicant and sign-in layouts; tests | Security & compliance, OP-22, OP-23, AX-13, design standards |
| **2. Configuration Studio** ✅ | Client management (Client Settings workspace, "View as client"), client users, staff and roles, product catalogue (requirements, result forms, consents), applicant form builder with versioned templates and consent texts, price lists, bundles, holiday calendar | OP-19–OP-22, 9.1, 9.2, BL-01, BL-12 |
| **3. Applicant experience** ✅ | Secure expiring invitations, dynamic form from template + products, consent and e-signature, signed release for on-behalf entry, uploads, address autocomplete (Geoapify) and ZIP lookup, employment form rules, save and resume | AX-01–AX-14, CP-05a/b |
| **4. Client Portal** ✅ | New order, bulk upload, edit while Requested, order tracking with completed results, downloads, team management, company profile | CP-01–CP-16 |
| **5. Operations Console** ✅ | Work queues, assignment, case workspace, result entry with two save actions, verifications, corrections and reopening, add or remove searches, business-day counter, staff attribution, notes and messages | OP-01–OP-18, OP-14a, OP-23a |
| **6. Reports** ✅ | Report design (sample for approval first), automatic per-search and full PDFs, manual upload backup, secure downloads | RP-01–RP-08 |
| **7. Notifications** ✅ | Email templates, per-client settings, reopen notifications, reminders | Section 12 |
| **8. Billing** ✅ | Invoices, re-invoicing reopened work, quantity and price overrides, third-party fees, payments, client invoice view | BL-01–BL-13 |
| **9. Dashboards & Activity Explorer** ✅ | Management and staff quality views, audit search and export | OP-23b/c, Section 13 |
| **10. Data migration** ✅ | Import of legacy clients, users, applicants, orders, results and documents with reconciliation reports | Section 17 |
| **11. Hardening & launch** | Penetration test fixes, performance, backups, deployment, training material | Section 16 |

## Part 2 – what was delivered

- **Clients** (`/ops/clients`): list and search; Client Settings workspace with Profile, Users (invite by reset link, user limit, role, deactivate, reset two-step login with reason), Bundles, Pricing (client prices with mandatory reason), Settings (status, user limit, two-step login, notifications, mandatory reason) and Activity; read-only **View as client** preview that never signs in as a client.
- **Staff & roles** (`/ops/staff`, `/ops/roles`): invite staff by reset link, edit with mandatory reason, reset two-step login, role permission matrix (Owner locked, at least one active Owner always kept), add roles. UI edits survive `dae:sync-roles`.
- **Holidays** (`/ops/holidays`): yearly calendar, add a day, add US federal holidays (observed dates) for any year.
- **Products** (`/ops/products`): 67 legacy searches seeded (`legacy_id` = old `product_id`); draft → active → retired (never deleted); applicant information requirements; result form builder (yes/no, text, long text, date, choice list, number; record-found flag); consents; standard price with mandatory reason; history.
- **Form builder** (`/ops/forms`): templates per country, state or client; copy from another template; page editor with reorder, state-specific pages and “applicant only” flag; publishing freezes the pages and consent wording into an immutable version.
- **Consent texts** (`/ops/consents`): versioned wording; starting texts are marked as drafts to be replaced with counsel-approved wording.

Not yet used by the rest of the system (arrives later): the applicant form renders templates in Part 3; orders use products, bundles and prices in Part 4; the business-day counter uses holidays in Part 5.

## Part 3 – what was delivered

- **Ordering (minimum, completed in Part 4):** Client Portal → New order: applicant name and email, a package (bundle) and/or individual searches, and who completes the form (email the applicant, or fill in on their behalf). Prices are copied onto the order. Orders list, order page with status, searches, submitted answers (SSN masked), consents, documents and history. Resend invitation (older links stop working).
- **Secure invitation links:** 48-character random token, only its SHA-256 hash stored, valid 14 days (`APPLICANT_INVITATION_DAYS`), replaced on resend, closed once submitted.
- **Dynamic applicant form:** pages come from the published form version of the client (or the country default); "Sections required by ordered products" expands to one page per section with the strictest rules of all ordered products; state-specific pages (e.g. California notice) appear only for residents of that state; CA/MN/OK free-copy request.
- **Consents and e-signature:** each acceptance stores the exact consent version, a hash of the text shown, time, IP and browser; the signature is the typed full name, checked against the applicant's name. Consents are immutable.
- **On behalf of the applicant:** applicant-only pages (e-signature) are replaced by a mandatory upload of the authorization signed by the applicant, plus a confirmation.
- **Employment rules:** no franchise or military fields; "I currently work here" can be ticked and unticked (end date and reason for leaving appear again).
- **Addresses:** ZIP → city/state from a built-in US table (GeoNames, CC BY 4.0, ~41,000 ZIP codes); address autocomplete through Geoapify, proxied by the server so the key is never sent to browsers (`GEOAPIFY_API_KEY`; without a key, addresses are typed manually). No previous-address page.
- **Schools:** the Education page suggests school names from a built-in list of about 44,600 high schools, colleges and universities (US: NCES IPEDS, Common Core of Data and Private School Survey, public domain; other countries: Hipo university-domains-list, MIT). Choosing one fills in city, state and country. The search runs on our server (`/lookup/school`), so nothing typed is sent elsewhere; unlisted schools can be typed in full. Sources and refresh steps: `database/data/README.md`.
- **Uploads:** photo ID and supporting documents (JPG, PNG, HEIC, WEBP, PDF, 10 MB) on the private disk, downloadable only by users of the same client.
- **Save and resume:** every page is saved when completed; the applicant can close the form and continue with the same link.
- **Privacy:** date of birth, national ID and every section answer are encrypted in the database and never written to the audit history in clear text. Answers as submitted are kept in `original_data` for later staff corrections (Part 5).

## Part 4 – what was delivered

- **Dashboard (CP-01):** live counts, recent orders, *Needs your attention* (expired or unopened links, forms to fill on behalf, new messages) and recent activity.
- **Bulk upload (CP-03):** CSV template, check step with an error per row (missing names, invalid or duplicate emails), then one order and invitation per valid row; up to 200 rows.
- **Edit while Requested (CP-04):** correct applicant information section by section (the applicant's original answers are kept in `original_data`) and add or remove searches; searches added to a submitted order show which information is still needed. Read-only once Ongoing.
- **Release form (CP-05b):** printable blank authorization from the order's consent texts, linked from the order and the on-behalf release page.
- **Invitations (CP-06):** change the applicant's email and resend (earlier links stop working); sent and opened dates shown. Automatic reminders come with notifications (Part 7).
- **Orders list (CP-09):** status, text, date range, search and requester filters; CSV export without SSN, date of birth or any turnaround information.
- **Messages (CP-10):** secure messages with Data At Ease on each order; staff appear as “Data At Ease”, never by name. Staff reply from the case workspace (Part 5); email alerts in Part 7.
- **Team (CP-12):** Client Administrators invite users (within the limit set by Data At Ease), change roles, deactivate and resend invitations; they cannot lock themselves out.
- **Company profile (CP-13):** contact details, address and the client-controlled email preferences; "report reopened" emails stay a Data At Ease setting.
- **Date format:** System settings → MM/DD/YYYY (default), DD/MM/YYYY or YYYY-MM-DD for every date field and displayed date.

## Part 5 – what was delivered

- **Work queues (OP-02):** Requested, Ongoing, My work, Due soon, Overdue, Waiting on applicant, Completed, All; filters by client, assignee and text; bulk **Move to Ongoing** (OP-03, staff only) and bulk assignment (OP-04).
- **Business-day counter (OP-07/07a):** from REQUESTED to COMPLETED in Atlanta time, excluding weekends and the holiday calendar, continuing after a reopen; colour-coded against the longest product target (`turnaround_days`). Super Admin only.
- **Case workspace (OP-05/06):** searches with status, outcome and attribution; applicant information with originals; full SSN shown only on request and logged; consents, documents, signed release; internal notes; client messages (staff appear as “Data At Ease” to clients); history.
- **Findings (OP-10/11/12):** result forms from the product configuration; **Save & Complete** / **Save & Keep Ongoing**; per-entry verification for employment, education, references and licences; edit or delete with a reason (a completed search returns to Ongoing); findings encrypted at rest and never copied into the audit log.
- **Reopen (OP-13):** a single search or the whole case, with a reason; the case follows its searches.
- **Applicant information and searches (OP-14/14a):** staff add, edit or delete entries and add or remove searches at any status, with a reason; originals kept.
- **Verification attempts (OP-15), third-party fees (OP-18), staff attribution per search (OP-23a).**
- **Emergency completion of the form by staff**, with the same signed-release rule as clients (CP-05b).
- **Operations dashboard (OP-01), global search (OP-08) and duplicate-applicant warning (OP-09).**

Not in this part (proposed items to schedule): saved queue views, request-more-information pause (OP-16), quality review (OP-17).

## Part 6 – what was delivered

- **Automatic PDFs:** per search as soon as it is completed (RP-01); the full report when the case is completed (RP-02); rebuilt from the latest data on each download and unavailable while reopened (RP-04).
- **Layout (RP-05):** Data At Ease header, applicant identifiers masked (SSN last 4, year of birth only), summary page with result pills and a review banner, per-search details with sources and completion dates, confidentiality footer with Atlanta time, page numbers, and the official CFPB *Summary of Your Rights Under the FCRA* appended unchanged (`resources/reports/`). No staff names, turnaround or day counts.
- **Manual upload backup (RP-03/03a):** for the full report and each search, only once completed; replace or remove; Super Admin sees both versions; the client gets the upload when present.
- **Signed authorization PDF (RP-07):** each consent with its exact wording, version, typed signature, date, IP and text fingerprint, plus the signed release when completed on behalf.
- **Secure delivery (RP-06):** downloads only for signed-in users of the right client (or staff), every download logged.
- **Client Portal:** findings of completed searches, record-found flags, per-search PDF and full report downloads, signed authorization.

## Part 7 – what was delivered

- **Events (Section 12):** applicant reminders; form submitted (client and Data At Ease); search completed and order completed (client, per Client Settings); report reopened (client, only when the client's setting is ON; one email when a whole case is reopened); messages in both directions; morning summary of due-soon and overdue cases for staff. Invoice emails come with Part 8.
- **Channels:** email and an in-app notification centre (bell with unread count) in both the Client Portal and the Operations Console.
- **Preferences:** per client (Client Settings / Company profile) and per user (*My notifications*): email and/or in-app for each event, and "orders I placed" or "all orders" (staff: "assigned to me" or "all cases").
- **Templates (OP-24):** Super Admin edits subject and message per event, for everyone or one client, with placeholders and a live preview.
- **Privacy:** emails never contain SSNs, dates of birth, findings or document links; they link to the secure portal.
- **Reminders:** on the days set in System settings (default 2, 5, 9 days after the invitation) with the same secure link; each reminder sent once; stop when the form is submitted or the link expires.
- **Scheduler:** one cPanel cron job (`php artisan schedule:run` every minute); System settings shows whether it is running.
- **Operations mailbox:** optional shared address that also receives "new case" and "client message" emails.

## Part 8 – what was delivered

- **Ready to bill (BL-01–BL-04):** completed searches, third-party fees and fixed-price packages that are not invoiced yet, per client, for a billing period. Prices are fixed when the order is placed; later price-list changes never change what is billed.
- **Draft invoices (BL-05–BL-11):** one draft per client from the selected work. Staff can change quantity and unit price (with a reason), remove a line (the work goes back to *Ready to bill*), add an adjustment or discount, and add a note. Drafts show a DRAFT watermark on the PDF and are never visible to clients.
- **Issuing (BL-13):** sequential numbers (`INV-2026-0001`, credit memos `CN-2026-0001`; prefixes set under Billing details), due date from the payment terms, and the invoice is locked. Mistakes on an issued invoice are corrected with a credit memo.
- **Reopened after invoice (BL-12):** when invoiced work is reopened it appears on its own list; once it is completed again, staff choose *Bill again* (a "Re-check" line on the next draft) or *No further charge*, with a reason.
- **Search billing card:** on each search, staff with pricing rights set quantity (for example several counties), price or no charge, with a reason, until the search is on a draft or invoice.
- **Payments:** ACH, check, wire, card or other, with reference; part payments; overpayment is refused; status moves Issued → Partially paid → Paid.
- **Overview:** outstanding balance, overdue amount, unbilled value and an ageing table (current, 1–30, 31–60, 61–90, 90+ days) per client.
- **Client Portal:** *Invoices* (for users with the "view invoices" right): issued invoices and credit memos only, PDF download and an account statement PDF.
- **Emails:** "invoice issued" and one "invoice overdue" reminder to client billing users and the company email (daily scheduled check).
- **Billing details:** business name, address, tax ID, payment instructions, prefixes, payment terms and tax rate, entered by Data At Ease under *Billing → Billing details*.

## Part 9 – what was delivered

- **Activity Explorer (OP-23, OP-23b):** one page listing every addition, edit, deletion, status change, sign-in, view, download and export. Filters: person (or kind of user), date range, client, case reference, applicant, search type, kind of action or one action, kind of record, and free text (reason, name, IP address). Each entry shows old and new values, the reason, and details (IP address, page, browser). CSV export (up to 50,000 rows); exports are themselves recorded. Secrets stay redacted. Audit entries now carry the case, search, search type and applicant they belong to; existing entries were filled in.
- **Management dashboard (Section 13):** for a chosen period (presets or custom dates) and optionally one client: orders placed and completed, searches completed, average turnaround in business days, record-found rate, value of completed work and net invoiced; charts by month; tables by client, by search type and by month, each exportable to CSV.
- **Staff quality (OP-23c):** per staff member, searches completed by type, how many were later reopened or had findings corrected, reopen rate, corrections they made, and average business days to complete; a page per person listing the searches reopened or corrected and why. CSV export. Never shown to clients.
- **Client dashboard:** orders by month and, for users who can view invoices, a spend summary (invoiced this year, open balance, last six months). No turnaround figures.
- **Saved views:** each user saves filters on the work queues, invoice list, Activity Explorer and portal order list, and can choose one to open by default.
- **Result wording:** standard phrases for findings, per search type or for all, inserted with one click while entering results (three starter phrases included).
- **Keyboard shortcuts** in the Operations Console: `/` search, `j`/`k` move through a list, `Enter` open, `x` select, `g` + letter to jump between pages, `?` for help.
- **New permission:** "View management insights and staff quality" (Owner by default). The Activity Explorer uses "View audit history".

## Part 10 – what was delivered

- **Import engine** (`php artisan dae:import-legacy` and *Operations Console → Data migration*) reading a copy of the old database: clients, packages, client users, orders and applicants (SSNs encrypted), status and history, applicant information, consents with signatures and copy requests, findings from the 64 per-search tables, per-entry verifications, documents (copied into private storage, unsafe file types refused), client messages and third-party fees.
- **Known data mismatches corrected**: MEDL, statewide SSN trace and statewide criminal results saved under the wrong product, and the shared national / New York sex-offender table.
- **Test runs** that do everything and keep nothing; **reconciliation report** per run (rows in the old system, imported, already imported, left out, problems), **spot checks** and a problems CSV.
- **Safe to repeat**: every new record is mapped to its old row, so a catch-up run only adds what is new.
- **Rollback** of a whole import before go-live (blocked automatically once new work exists on imported orders).
- **New passwords at first sign-in**: old passwords are not carried over; imported client users receive invitations to choose one.
- Work completed in the old system is never billed again; open searches are billed at current prices.
- Runbook: [docs/MIGRATION.md](MIGRATION.md).
