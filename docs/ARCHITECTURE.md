# Architecture

## Overview

One Laravel application serves three experiences:

```
                 ┌──────────────────────────── Laravel 13 ────────────────────────────┐
 Data At Ease staff │  /ops      Operations Console   guard "staff"  → staff_users        │
 Client users    │  /portal   Client Portal        guard "client" → client_users       │
 Applicants      │  /apply    Applicant form       signed, expiring token (Part 3)      │
                 │                                                                      │
                 │  Shared: audit history · roles & permissions · design system         │
                 └──────────────────────────────── MySQL / MariaDB ─────────────────────┘
```

### Why one application?

The legacy system was two copies of similar code sharing one database and one session cookie, and it accepted a client's session in the Super Admin panel. A single codebase with **separate guards** removes the duplication and makes the separation explicit and testable (`tests/Feature/AreaIsolationTest.php`).

## Security model (Part 1)

| Concern | Implementation |
|---|---|
| Passwords | bcrypt via Laravel `hashed` cast. Minimum 12 characters with mixed case, number and symbol; checked against breached-password lists in production. Rehashed automatically if the algorithm cost changes. |
| Two-step login | TOTP (authenticator apps) with 8 single-use recovery codes. **Mandatory for staff**; enforceable per client company (`companies.require_two_factor`). The secret is stored encrypted and is not written to the database until the first code is confirmed. |
| Sign-in flow | The password step does **not** sign the user in when two-step login applies: the user is parked as "pending" for 10 minutes and signed in only after the code is verified. The session ID is regenerated on sign-in. |
| Brute force | `throttle:login` (5 per minute per email+IP, 30 per minute per IP) and `throttle:two-factor` (5 per minute per session). |
| Account state | `account.usable` middleware signs a user out on their next request if the account or client company is deactivated, or if a required two-step login was removed. |
| Area isolation | Separate guards, providers, password-reset tables and route groups. A client session cannot open `/ops`, and staff credentials are not accepted on `/portal`. |
| Sign in as a client user | Staff with `clients.sign-in-as` (Owner by default) can open the Client Portal as an active client user from Client Settings > Users > Manage, with a required reason (`App\Support\Impersonation`, `SignInAsController`, `GuardImpersonation` middleware). No password is used or revealed and no sign-in event is fired for the client. The staff session stays signed in; the client session lasts 60 minutes and ends on Return, on staff sign-out or when the permission is removed. Two-step login, team and notification settings stay closed. Audit rows made meanwhile carry the staff member as actor ("Name (signed in as Client)"). |
| Authorisation | `spatie/laravel-permission`, roles per guard in `config/roles.php`. Staff role **Owner** has every permission (`Gate::before`). |
| Audit history | `audit_logs` table, append-only (model refuses update and delete). Records actor, event, old and new values, reason, IP, user agent and URL. Secrets are redacted. Sign-in, sign-out, failed sign-in, lockout, 2FA enrolment and recovery-code use are recorded. |
| Browser hardening | `SecurityHeaders` middleware: strict Content Security Policy (no inline scripts or styles, no third-party origins), `X-Frame-Options: DENY`, `nosniff`, strict referrer policy, HSTS on HTTPS. |
| Configuration | All credentials come from `.env` (never committed). Session cookies are HTTP-only, and `secure` in production. |

## Code organisation

| Path | Purpose |
|---|---|
| `app/Support/AuthArea.php` | The `ops` and `portal` areas: guard, password broker, routes, usability rules |
| `app/Http/Controllers/Auth/*` | Shared sign-in, two-step login and password-reset controllers |
| `app/Http/Middleware/EnsureAccountIsUsable.php` | Signs out deactivated accounts |
| `app/Http/Middleware/SecurityHeaders.php` | Browser security headers |
| `app/Support/Audit.php` | `Audit::withReason()`, `Audit::event()`, `Audit::withoutAuditing()` |
| `app/Models/Concerns/Auditable.php` | Automatic audit of create, update, delete and restore |
| `app/Subscribers/RecordAuthenticationEvents.php` | Writes sign-in activity to the audit history |
| `app/Services/TwoFactorService.php` | TOTP secrets, verification, QR codes, recovery codes |
| `config/roles.php` | Roles and permissions per guard |
| `public/assets/dae/` | Liquid Glass CSS and JS (no build step) |

## Time zone

`config/app.php` uses `APP_TIMEZONE`, default `America/New_York` (Atlanta, with daylight saving). All timestamps are stored and shown on Atlanta time.

## Editing a completed report

`/ops/cases/{order}/report/edit` shows the full report as a page that looks like
the PDF. The report itself is served by `report/edit/page` inside a frame, with
its own Content Security Policy (styles only, no scripts) so the PDF stylesheet
can be reused unchanged; `glass.js` makes the parts marked `data-region` (header
subtitle, header document block, body, footer) editable from the parent page.

On save, `ReportCorrection::saveEdited()` cleans the HTML (`App\Support\ReportHtml`:
document markup and report classes only), renders the PDF with `reports.edited`,
and stores it as the order's `report_upload`, which is what the client downloads.
The PDF the client had before becomes a `report_version` file and the edited
text is kept as a `report_source` file, so the next edit starts from it. Both
categories are in `Document::HIDDEN_FROM_CLIENTS`. Per-search PDFs are not changed.

## Team notifications (staff to staff)

`Notifier::assigned()` and `Notifier::teamUpdate()` keep the team informed in the notification bell (`config/notifications.php`):

- **Assigned to You** (`case_assigned`): the person a case or search is assigned to, unless they assigned it themselves. Email and bell.
- **Email Sent on a Case** (`case_email_sent`): verification emails, emails to the applicant and messages to the client.
- **Case Updates from the Team** (`case_updated`): a search completed, reopened (with the reason), completed findings changed, searches added or removed, a note added, a case completed or reopened (`CaseProcessing::team()`).

Team updates go to everyone assigned to the case or one of its searches, and to staff who chose "All cases". Staff who manage staff (Owners) default to "All cases"; everyone else defaults to the cases assigned to them. The person who made the change is never notified. Both team updates are bell-only by default; each person can switch email on under My Notifications. An event's `defaults` key sets the default channels, and `scope` (a label) replaces the "Which cases" menu when it does not apply.

## Staff access (round 21)

Every Operations Console menu item has its own permission (`config/roles.php`, grouped under `staff.groups` in sidebar order): Templates `templates.manage`, Staff Quality `staff-quality.view`, time-off approvals `time-off.review`, System Emails `emails.manage`, Data Migration `migration.manage`, Design System `design-system.view` (Owner only by default). Migration `2027_01_01_000100_split_staff_permissions_per_menu_item` gave each new permission to the roles and people that had the permission it split from.

Per person (Staff > a person > What This Person Can Do): with a role, the role's permissions are fixed and extra ones can be ticked (stored as direct permissions, `model_has_permissions`); with **Custom Access** (role value `custom`) the person has no role and exactly the ticked permissions. Changes are audited as `role_changed` and `permissions_changed`. `StaffUser::accessLabel()` shows "Operations + 2 extra" or "Custom Access".

Client setting `order_notes_required` (New Client and Client Settings > Account): "Notes for Data At Ease" on New Order is optional or required.

## Team Chat (round 22)

Operations Console > Team Chat (`ops/chat`, permission `chat.use`, given to every staff role): one-to-one and group conversations between staff. Tables `chat_conversations`, `chat_participants` (who is in it, `last_read_message_id`, `left_at`), `chat_messages` (soft-deleted when its author deletes it) and `chat_message_orders`.

- **Privacy:** every query goes through `ChatConversation::for($staff)`; only current members can open, poll, send to or search a conversation (no Owner override). Message text is not copied into the audit history; starting chats, groups, members joining or leaving and deleted messages are audited (`chat_*` events).
- **Mentions:** typing `@` and two letters of an Order ID or applicant name offers cases (`ops.chat.mentions`, needs `cases.view`); `@DAE-A-3` in a sent message is linked to the case (`chat_message_orders`) and shown as a link.
- **Search:** the box finds text in your conversations, and messages that mention a case by its Order ID or applicant name (`TeamChat::search`).
- **Live:** no websockets (cPanel): the open conversation asks for new messages every 5 seconds (`ops.chat.poll`), the sidebar badge every 30 seconds (`ops.chat.unread`). Enter sends without reloading; everything also works as plain forms.

Client Portal > Team is view only (round 22): Data At Ease creates and changes client users under Clients > Users.

## Time off and date fields (round 23)

- Time-off days count Monday to Saturday; Sundays and holidays are not counted (`TimeOffRequest::isWorkingDay`). Case turnaround (`BusinessDays`) still skips Saturdays and Sundays. A request's `days` is counted from its dates when read, so requests made before this change follow the same rule.
- Types offered: Vacation, Sick, Other. Older types (Personal, Bereavement, Unpaid Leave) keep their names on existing requests and count as Other in totals.
- My Days Off (every staff member): approved days by type and by month for This Month, Year to Date, Last 12 Months or a past year (`?my=`).
- Date and month fields use the site's own calendar (glass.js, `.calendar-pop`), not the browser picker: one open at a time, closes on a pick, Escape or a click elsewhere, keyboard arrows and Page Up/Down. `data-date-link="other-id"` opens a field at another field's date and marks it (End Date after Start Date).

## Round 24

- **Due Soon, Overdue and targets removed:** no turnaround targets, day-counter colors, Due Soon/Overdue queues, dashboard card or daily digest (`dae:due-digest` deleted). The Days counter still shows business days, without a target.
- **Personal details:** Other Names Used and Country of Issue are no longer asked; the SSN is always required (unless one is on file). An SSN saved without a country gets `id_country = US`.
- **Uploads:** applicant uploads are sent by glass.js (`data-upload-form`) with a JSON reply and one automatic retry if the connection drops (Safari reusing a closed connection), plus type and size checks in the browser.
- **Signed authorization PDF:** one page (`compact` layout: no applicant summary or disclaimer), the authorization text exactly as signed with `{company}` and `{applicant}` filled in, then the signature details. New authorization wording in `App\Support\ConsentWording` (new version via migration; earlier signatures keep their version).
- **Request Documents:** Email Candidate tab > Request Documents emails a secure link (`/upload/{token}`, token stored as SHA-256, valid 14 days). Files are stored as `requested_document` (Data At Ease only, hidden from clients); the candidate's notes are encrypted on `document_requests.notes`. The requester and the people assigned get a bell notification.
- **Upload Order:** the Client Portal's Bulk Upload is now one order per Excel file. `BulkOrderController::rows()` builds a template per client (their packages as a drop-down, every search Yes/No; hidden column D holds the keys); `App\Support\SimpleXlsx` writes and reads it (no spreadsheet library).
- **Sorting and filters:** `App\Support\OrderSort` sorts the portal Orders list and the Work Queues; the Work Queues have More Filters (ordered from/until, search).
- **Team Chat:** `@Full Name` mentions colleagues in the conversation (bell notification `chat_mention`); replies (`chat_messages.reply_to_id`) form threads (`?thread=`), with "N Replies" links and quotes.

## Report notices (round 25)

Report PDFs end with notices from `App\Support\ReportNotices`, stacked: WARNING (an SSN search is in the report), CAUTION (a criminal search; civil court searches excluded), DISCLAIMER (always). The old "prepared this report at the request of…" paragraph and the Report Summary's "needs review" box are removed. Result badges hang their padding outside the text (`margin-left: -6px`), so badge text lines up with the column and the dates below; every search section uses the same label-column width.

## Two-step login per role (round 25)

Staff & Roles > Roles & Permissions > Two-Step Login: on or off per staff role (Owner included) and for Custom Access people, stored in system setting `staff_two_factor` (role name or `__custom` => bool; missing = on). `StaffUser::requiresTwoFactor()` reads it; `asksForTwoFactor()` decides whether sign-in asks for a code (for staff only when required; clients unchanged). Changes need a reason and are audited (`two_factor_policy_changed`).

## Consent wording reaches the form (round 25)

A published applicant-form version holds a copy of each consent text. `FormTemplate::publishConsentUpdates()` publishes a new version with only the consent texts refreshed when a consent has a newer version (called when an order is placed). `Order::useCurrentConsentWording()` moves an order nobody has signed yet to that version (same pages); it runs when the form or the printable release is opened. Signed orders keep the text that was signed. The printable release (`portal/orders/release`) and the hand-signed release PDF (`reports/signed-release`) use the signed-authorization layout and only the signature page's text (`Order::releasePages()`).

## Team Chat reactions and attachments (round 25)

Reactions (`chat_reactions`, kinds in `ChatReaction::KINDS`: 👍 ❓ ✅ ❌) toggle per person; the conversation poll also returns the reaction bars of the last 100 messages. Attachments are `documents` owned by the message (category `chat_attachment`), up to 5 per message, 10 MB each; served only to conversation members (`ops.chat.attachment`). Images pass through `App\Support\ImageCompressor` (GD): scaled to at most 2560 px, photos JPEG quality 85, PNG kept lossless at maximum compression, and the original kept when that is smaller. Pasting a screenshot into the message box attaches it.

## Dashboard widgets (round 25)

Both dashboards render `partials/dashboard-grid` with the widgets from `App\Support\DashboardLayout` (`WIDGETS` lists each area's widgets, default width in 12-column units, default visibility and permission). Widget bodies live in `resources/views/{ops,portal}/widgets/{key}.blade.php`, optional header controls in `{key}-tools.blade.php`. Each person's layout (order, width, height, collapsed, hidden) is a system setting `dashboard_layout.{area}.{user id}`, saved by `DashboardLayoutController` (`PUT …/dashboard/layout`, `POST …/dashboard/layout/reset`; the area comes from the route default). Moving, resizing and collapsing are in `glass.js` (data-widget hooks).

## Sales outreach (round 26)

Operations Console > Finance & Oversight > Sales (`ops/sales`, permission `sales.manage`, given to the Owner role; others can be given it on Staff & Roles). Never visible in the Client Portal. Tables:

- `sales_leads`: one row per company (`company_name`, optional `notes`, `created_by`, `last_contact_at` kept in step with its entries for sorting). Adding a company whose name is already listed (any capitalization) adds the entry to the existing company instead.
- `sales_contacts`: one row per contact attempt (`person_name`, `email`, `phone` formatted by `App\Support\Phone`, `link`, `note`, `staff_user_id`). `created_at` is the automatically recorded date and time of the entry.

Links are stored as `https://` web addresses (`SalesController::normalizeLink()` / `isWebLink()`); anything else, such as `javascript:` or `mailto:`, is refused, and links open in a new tab with `rel="noopener noreferrer nofollow"`. Both models are `Auditable` and soft-deleted; entries are always loaded through their company (`$lead->contacts()->findOrFail()`), so an entry cannot be reached through another company's URL.

`x-field` takes `:old="false"` where several forms on one page share field names (the Add Entry form and each entry's edit dialog): that field then ignores the old input and errors of the form that was submitted. Each form posts `_form` to say which one it was.

## Team Chat typing and read receipts (round 26)

- **Typing:** while someone types, the page posts `ops.chat.typing` at most every 3 seconds (and `stopped=1` when the box is emptied; sending clears it). `TeamChat::typing()` keeps `staff id => expiry` (6 seconds) in the cache under `chat-typing:{conversation id}`, so there is no table. The poll (now every 3 seconds) returns `typing`: "Megha is typing…" / "Megha and Raj are typing…".
- **Read receipts:** from `chat_participants.last_read_message_id`. `TeamChat::readReceipts()` puts each colleague's name under the latest of my messages they have read ("Read by Megha", "Read by everyone" when every other member has read it in a group). Shown at the bottom of my bubbles (`[data-chat-read]`) and refreshed by the poll (`reads`).

## Styles and scripts follow the application (round 26)

On cPanel the web folder (`public_html/data`, `public_path()`) is separate from `dataatease-app`, so an update that replaced only the application left old files in `public_html/data/assets`. `App\Support\AssetSync` (run by the `SyncPublicAssets` web middleware on GET requests) compares the shipped `dataatease-app/public/assets` with the web folder once per uploaded version (cache key from the shipped files' time stamps) and copies any file that differs (nothing is deleted; each file is written to a temporary name and renamed). If a file cannot be written, users with `settings.manage` see a notice in the Operations Console. Locally, where both folders are the same, it does nothing.

## Possibly screened before (round 26)

`App\Services\DuplicateApplicants` (Operations Console case page only; it looks across every client, so the Client Portal never uses it) flags earlier applicants that match by the same full SSN (any name, any time), the same name and date of birth (any time), or the same name and SSN last four within 180 days (unless both full SSNs are known and differ). SSN and date of birth are encrypted, so candidates are narrowed by `national_id_last4` or name first, and only those are decrypted and compared. The SSN is never shown in the notice, only the reason.

## Editing findings (round 26)

Anyone with `results.enter` can enter and change findings while a search is not completed (drafts). `results.edit` ("Edit completed findings") controls only changes to a completed search's findings (with a reason) and the Edit Report screen. Without it, a completed search shows a "Completed Findings Are Locked" notice and a grayed-out, read-only form, and the server refuses the change (403).

## Time off and notifications (round 26)

- Owners do not take time off: `StaffUser::takesTimeOff()` / scope `whoTakeTimeOff()` and `TimeOffRequest::fromEmployees()` leave them out of the request form, My Requests, My Days Off, the review list, the reports, the employee filter and the dashboard widgets.
- Only a pending request can be canceled; approved time off stays.
- Reviewers see a red count of pending requests on the Team Management (formerly Staff Quality) menu item and on the Time Off tab.
- `PlatformNotification` sends in-app first, then email: an email that fails no longer costs the in-app notification and the bell badge.

## Collapsible sidebar sections (round 26)

In the Operations Console, each sidebar section heading (`[data-nav-section]`, a button with a chevron) shows or hides its group (`.nav-group`). Hidden sections are remembered in localStorage (`dae.nav.collapsed`); the section of the current page always opens on load; a hidden section with an unread count shows a red dot. The icon-only sidebar always shows every item. The Client Portal is unchanged.

## Report: provided and verified (round 26)

In the PDF reports (`reports/_search-detail.blade.php`), each employment, education or other entry lists "Provided by the Applicant" (`Reports::providedFacts()`: employer, job title, dates, supervisor, phone, address, permission to contact, reason for leaving; or school, degree, major, dates attended, location, graduation) and then "Verified by Data At Ease" (the findings). Empty answers are left out; national ID fields never appear.

## Ready to Bill period (round 26)

Ready to Bill and the draft invoices it creates include only work completed between "Billing Period From" and "Completed Up To" (before round 26, the From date was ignored and all older unbilled work was included). Unbilled work completed before the period is counted in a reminder (`Billing::unbilledBefore()`) with a link that widens the period. The table lists Applicant first and groups each applicant's searches (also the order of invoice lines).

## Editing issued invoices and the due date (round 26)

An issued (generated) invoice can be corrected: **Edit Invoice** (reason required, audited as `invoice_reopened`) returns it to draft status with its number, invoice date and payments kept; it shows the **Editing** badge and is hidden from the Client Portal until **Issue Again** (`Billing::reissue()`, audited as `invoice_reissued`). A reopened invoice cannot be discarded. Uploaded invoices keep their own Edit Invoice form. Staff choose the due date with the calendar when issuing; the payment terms only suggest it. Issuing an invoice sends the client an in-app notification only; no email.

## Changes After Invoice: fee differences (round 26)

Billing status `changed_after_invoice` marks an invoiced search whose third-party fee no longer matches the fee billed (`Billing::billedFee()`: fee lines on invoices that are not void). `CaseProcessing::saveFee()` calls `Billing::feeChanged()`: a draft invoice (or an issued invoice reopened for editing) holding the search gets its fee line updated; otherwise the search is flagged, or unflagged when the fee is back to what was billed. Billing > Changes After Invoice (route `ops.billing.review`) lists reopened and changed searches: **Bill the Difference** creates a draft with one "Additional third-party fee" line for the unbilled part, **Bill Again** bills a re-check at the search's price plus only the fee difference, **No Further Charge** settles it. A lowered fee is shown with a pointer to a credit memo. Migration `2027_01_09_000100_flag_fee_changes_after_invoice` (SQL `dataatease-db-update-round26c.sql`) flags existing cases.

## Reason for changing draft findings (round 26)

Changing or clearing a value in saved (draft) findings needs a reason, like changing completed findings; filling in a field that was still empty does not (`SearchController::findingsChanged()`). The reason is kept with the audit entry and on the search's "Edited findings" activity, which only staff see; the Client Portal shows only the case status history (with reopen reasons).

### Reorder (round 26)
- Portal New Order has a **Reorder** button next to Batch Order (`portal.orders.reorder`). Start typing a name, email or Order ID; matches (company-scoped, canceled orders excluded) refresh as you type.
- Choosing an order opens `portal.orders.reorder.show`: its searches are pre-checked (retired products are listed as not included) and can be unchecked or added to. The applicant's email can be corrected.
- `App\Services\Reorder::place()` places a new order (channel "Reorder of DAE-…") with its own applicant record, copying name, phone, date of birth and SSN (encrypted) and only the form sections the new searches need. Pages the copied answers satisfy under the current section rules are marked complete; content pages too.
- Consents, signatures, the signed authorization and uploaded documents are never copied: a new signed authorization is always required (uploaded or signed on screen when completed on the applicant's behalf, e-signed via the emailed link). Missing sections (e.g., Education added to an order that had none) are asked for.
- After saving a page the form now skips pages that are already complete (`ApplicationController::save`).
- Audit event `order_reordered` (from, pages carried). No database change.

### Permission popup and error pages (round 27)
- `App\Support\PermissionDenied` (registered in `bootstrap/app.php`): a 403 for a signed-in Operations Console or Client Portal user returns to the page they came from (same area, same site, never the refused page) with a "You Do Not Have Permission" popup (`partials/permission-denied`, included by `partials/flash`). Staff are told to contact management; clients, their company administrator.
- With no page to return to (a typed or bookmarked address), JSON requests, applicants and signed-out visitors: the branded `errors/403` page with status 403. `errors/page` also serves 404, 419, 429, 500 and 503; it avoids session and sign-in lookups so it renders when those fail.
- The Operations dashboard's View As Client menu and the preview banner's sign-in link now need every permission the Sign In link uses (`clients.view`, `clients.impersonate-view`, `clients.sign-in-as`), so they never lead to a refused page.

### Sign In As: return to where you started (round 27)
- The dashboard's View As Client links and the preview banner pass `return` (the page they are on). On the client page, a popup opened that way has `data-close-href`: closing it (X, Cancel, Escape) goes back there (`glass.js`).
- Every sign-in form sends `return` (the page it was started from); `Impersonation::start()` stores it as `return_to`, and Return to Operations Console, signing out of the portal, or a portal sign-in ending brings you back there (`SignInAsController::end`, `GuardImpersonation`). Without one, the client's Users tab as before.
- `Impersonation::safeReturn()` accepts only Operations Console addresses on this site.

### Text that fits (round 27)
- `tools/ui-check/fit.js` checks every page at 1440, 1024 and 390px for inputs, selects and placeholders whose text is cut off, and for pages that scroll sideways. Run it before delivering UI changes.
- Fixed from its first run: shorter placeholders (Team Chat "Search chats", top bar "Name, ID or client", Search page, Sales, Reorder, search picker); the top bar title no longer shrinks (the search box gives way); main-plus-side layouts keep the side column at least 270px wide; the payment and attempt forms stack their fields; client price boxes are wider; collapsible card titles put their note on a second line.

### Client Portal search; Customize View in the account menu (round 27)
- `Portal\SearchController` (`/portal/search`, route `portal.search`): the company's own orders (scoped with `Order::forCompany`) by applicant name (every word), email, Order ID or client reference, plus quick actions filtered by permission. `?dropdown=1` returns only the short list (`portal/search/_results`) that the dashboard box shows as you type (glass.js `form[data-quick-search]`); Enter opens the full page.
- The portal dashboard header has the search box instead of the Customize View and New Order buttons (New Order is in the top navigation). Customize View is in the account menu in both areas; off the dashboard it links to the dashboard with `?customize=1`, which opens the dialog.
