# Data migration from the previous system (Part 10)

This is the runbook for moving data from the old Data At Ease system (`admin/` and `superadmin/`, database `djvxhzkz_dq`) into the new platform. It covers Section 17 of the requirements: test runs, reconciliation reports, a rollback plan, and new passwords at first sign-in.

## What is imported

| Previous system | New platform |
|---|---|
| `company` | Clients (old number kept as `legacy_id`) |
| `pro_pack` | Client packages |
| `users` | Client users. Old passwords are **not** carried over, and users choose a new password from an invitation. Type 1 becomes Client Administrator and type 2 becomes Client Manager. |
| `packages` + `registerapplicant` | Orders with their applicants. The reference is `DAE-OLD-<old order number>`, or `DAE-OLD-P<request number>` if the applicant never registered. SSNs are encrypted. Unreadable dates of birth (such as `1970-01-01`) are left empty. |
| `reportmainstate` / `reportstatus` | Case and search status, with requested, ongoing and completed dates and the status history |
| `applicationcurrentaddress`, `applicationpreviousaddress`, `education`, `applicantexp`, `applicantreferences`, `pro_licence`, `pro_mvr` | Applicant information (current address, address history, education, employment, references, licences, driver's licence). Old fields with no place in the new form are kept in a `legacy_details` note. |
| `applicantsign` + `sendemail` | Consent "Authorization signed in the previous system", with date, IP address, typed name, signature image and free-copy request |
| 64 per-search result tables (`oig_ref`, `ccy_ref`, `5panel`, …) | Findings: record found yes/no, details and comment. Where the old pages saved several rows, the latest one is used. |
| `professional_ref`, `education_ref`, `employment_ref`, `pro_licence_ref` | Verification findings linked to the reference, school, employer or licence they verify |
| `applicantdocs`, `up_docs`, `downloadreport` | Documents (ID documents, internal documents and uploaded reports), copied into private storage |
| `discuss` | Client messages on the order |
| `thirpartyfees` | Third-party fee on the search |

Known mismatches in the old data are corrected on the way in:

- MEDL results were saved as product 5. They are imported as product 63.
- Statewide SSN trace results were saved as product 10. They are imported as product 61.
- Statewide criminal (unlimited) results were saved as product 39. They are imported as product 62.
- National and New York sex-offender results both live in `nso_ref` and are separated by their product number (7 or 55).

Searches completed in the old system are marked "billed in the previous system", so they never appear under *Billing → Ready to bill*. Searches still open are priced from today's price lists and billed normally once completed.

Requests that the applicant never started are imported as **cancelled** once they are older than the chosen number of days (90 by default). Newer ones stay "waiting for the applicant", and a new link can be sent.

Not imported:

- Super Admin accounts. Create staff afresh: they need two-step login.
- The old invoices. Billing in the old system was incomplete.
- Login and OTP tables.
- The client-specific direct-entry pages (Genentech, Becton, etc.). These are confirmed as no longer used.

Files are only copied if they are a safe document type (jpg, png, gif, webp, pdf, doc, docx, txt). Anything else, for example an uploaded `.php` file, is reported and left behind.

## Before you start

1. **Back up the new platform** (database and `dataatease-app/storage`).
2. **Copy the old database.** In cPanel → *MySQL Databases*, create an empty database such as `youruser_dataatease_old` and add your database user to it. Then use phpMyAdmin → *Import* to load a fresh export of the old database. The import only reads this copy and never changes it.
3. **Copy the old upload folder** (`samar/admin/upload`) to the server, **outside `public_html`**, for example `/home/youruser/legacy-upload`.
4. **Add to `dataatease-app/.env`:**

   ```
   LEGACY_DB_DATABASE=youruser_dataatease_old
   LEGACY_DB_USERNAME=youruser_dbuser
   LEGACY_DB_PASSWORD=********
   LEGACY_UPLOAD_PATH=/home/youruser/legacy-upload
   ```

5. Open **Operations Console → Data migration**. The page should show *Connected* and the number of rows in the old system.

## Test runs

1. Under **Leave out clients**, enter the old numbers of clients that should not move (for example `11` for the Test Company), then click **Test run**.
   - A test run does the full import inside a transaction and then undoes it.
   - Nothing is kept, and no files are copied (it only checks that they exist).
2. Read the report:
   - **Reconciliation:** for each kind of data, the rows in the old system and how many would be imported, were already imported, or were left out.
   - **Spot checks:** about ten cases spread across the data, compared side by side (name, number of searches, status, findings, SSN match). Open the same cases in the old Super Admin and compare.
   - **Problems:** every row that could not be imported as it was, with the reason. Download it as CSV.
3. Correct what can be corrected in the copy of the old database (for example missing emails for users), re-import the copy, and do another test run. Repeat until the report is clean enough to sign off.

The command line gives the same result: `php artisan dae:import-legacy --dry-run --files=/home/youruser/legacy-upload --skip-clients=11`

## Import (cut-over)

1. Put the old system into read-only use, or stop taking new orders there, so no data changes during the move.
2. Take a fresh export of the old database and load it into the copy (step 2 above). Refresh the upload folder too.
3. Back up the new platform.
4. On **Data migration**, type `IMPORT` and click **Import**. Each order is imported in its own transaction, so a problem with one order does not stop the others. Documents are copied into private storage.
5. Check the report and the spot checks. Open several imported cases in the Operations Console, as well as the same orders in the Client Portal (using *View as client*).
6. **Run again if needed.** Running the import again only adds what is new. Already imported rows are recognised and skipped, so a final catch-up run just before switching over is safe.
7. **Invite the client users:** *Data migration → Invite imported client users*. Each user gets an email to choose a new password. The link is valid for 72 hours, and you can send it again for anyone who missed it. Email must be set up first (*Email* page).
8. Point users to the new address and retire the old system. Keep the old database copy, read only, for reference.

## Rollback plan

- **Before go-live:**
  - Open the import's report and use **Roll back this import** (type `ROLL BACK`). Everything that import created is deleted: clients, users, orders, applicants, findings, documents (including copied files) and messages.
  - Fix the old data and import again.
  - Command line: `php artisan dae:import-legacy --rollback=<run number>`.
- **After work has started in the new platform:**
  - Rollback is blocked as soon as anyone adds or changes findings, messages, applicant details or status on an imported order, or bills it. This protects new work.
  - To start over at that point, restore the backup taken in step 3 of the import.
- **If the new platform must be abandoned at cut-over:** the old system is unchanged, because the import only reads a copy of its database. Switch users back to it.

## Audit history

Each test run, import and rollback is recorded in the Activity Explorer, with who ran it and the counts. Individual imported rows are not written to the audit history one by one, because that would add hundreds of thousands of "created" entries. The import report and `legacy_import_map` record exactly which old row became which new record.
