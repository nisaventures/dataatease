# Database design

This is the target data model for the whole platform. Tables are created in the part that first needs them; **Part 1 tables exist now** and the rest are the agreed design, refined as each part is built.

## Design principles

1. **Configuration, not code.** Products, applicant form pages, consent texts and prices are rows, not PHP files. The ~60 near-identical legacy `*_ref` result tables become one `search_results` table driven by each product's result-form definition.
2. **Real relationships.** Every link is a foreign key; client data always carries `company_id`.
3. **Nothing is silently lost.** Business data is soft-deleted, the applicant's original answers are kept beside any staff correction, and every change is in `audit_logs`.
4. **Snapshots where history matters.** Orders keep the form-template version, consent-text version and price that applied at the time.
5. **Sensitive data is encrypted.** National ID numbers (SSN and others) are encrypted at rest, with only the last 4 digits stored in clear for display and matching.
6. **Migration-ready.** Core tables carry `legacy_id` so the old data can be migrated and reconciled (Part 10).

## Entity overview

```mermaid
erDiagram
    companies ||--o{ client_users : employs
    companies ||--o{ orders : places
    companies ||--o{ price_list_items : "custom prices"
    companies ||--o{ bundles : has
    client_users ||--o{ orders : creates
    orders ||--|| applicants : "is for"
    orders ||--o{ order_searches : contains
    orders ||--o{ applicant_entries : collects
    orders ||--o{ applicant_consents : records
    orders ||--o{ form_progress : tracks
    orders }o--|| form_template_versions : "uses"
    products ||--o{ order_searches : "ordered as"
    products ||--o{ product_requirements : needs
    order_searches ||--o{ search_results : "has findings"
    order_searches ||--o{ reports : "per-search PDF"
    orders ||--o{ reports : "full PDF"
    order_searches ||--o{ invoice_lines : billed
    invoices ||--o{ invoice_lines : contains
    invoices ||--o{ payments : receives
    staff_users ||--o{ search_results : "entered / completed"
    documents }o--|| orders : "belongs to"
```

## Part 1: Foundation (built)

| Table | Purpose | Key columns |
|---|---|---|
| `countries` | ISO countries for every country list | `code` (PK, ISO-2), `name`, `phone_prefix`, `sort_priority` (US = 0, first), `is_active` |
| `staff_users` | Data At Ease staff (Operations Console) | `email` unique, `password`, `is_active`, `two_factor_secret` (encrypted), `two_factor_recovery_codes` (encrypted), `two_factor_confirmed_at`, `last_login_at/ip`, soft delete |
| `companies` | Client companies | `uuid`, name/contact/address, `country_code` → countries, `status` (active / suspended / closed), `max_users`, `require_two_factor`, `settings` JSON (notification preferences), `legacy_id` |
| `client_users` | Client Portal users | `company_id` → companies, `email` unique, two-factor columns, `legacy_id`, soft delete |
| `roles`, `permissions`, `model_has_roles`, … | Role-based access per guard | from `spatie/laravel-permission` |
| `audit_logs` | Append-only change history | `actor_type/id/name`, `event`, `auditable_type/id`, `company_id`, `old_values`, `new_values`, `reason`, `ip_address`, `user_agent`, `url`, `created_at` |
| `password_reset_tokens`, `staff_password_reset_tokens` | Separate reset tokens per area | |
| `sessions` | Server-side sessions | |

## Part 2: Configuration Studio

| Table | Purpose | Key columns |
|---|---|---|
| `products` | Screening products (searches) | `code`, `name`, `category` (verification, criminal, sanctions, registry, identity, drug, other), `description`, `status` (draft / active / retired), `per_entry` (result per applicant entry, e.g. each employer), `default_turnaround_days` (internal only), `source_url`, `legacy_id` |
| `product_requirements` | Applicant information a product needs | `product_id`, `section_key` (identity, address, employment, education, reference, licence, driver_licence, documents, custom), `min_entries`, `max_entries`, `years_history`, `custom_fields` JSON |
| `product_result_fields` | The findings form staff complete | `product_id`, `key`, `label`, `type` (text, textarea, yes/no, date, select, file), `options`, `required`, `sort` |
| `product_consents` | Consent documents a product requires | `product_id`, `consent_document_id` |
| `price_lists`, `price_list_items` | Standard and per-client prices | `company_id` (null = standard), `product_id`, `unit_price` (decimal 10,2), `currency`, `effective_from` |
| `bundles`, `bundle_items` | Named product bundles per client | `company_id`, `name`, `product_id` |
| `form_templates` | Applicant form per country, state, client or product mix | `country_code`, `state`, `company_id`, `name`, `is_default` |
| `form_template_versions` | Published, immutable versions | `form_template_id`, `version`, `published_at`, `published_by`, `pages` JSON snapshot |
| `form_pages` | Editable pages of a draft template | `form_template_id`, `key`, `type` (content, consent, signature, section, documents, review), `title`, `body`, `fields` JSON, `sort`, `applicant_only`, `is_required` |
| `consent_documents`, `consent_document_versions` | Disclosure and authorization texts with versions | `title`, `jurisdiction`, `body`, `version`, `published_at` |
| `holidays` | US holidays excluded from the business-day counter | `date`, `name` |

## Parts 3–5: Orders, applicants and processing

| Table | Purpose | Key columns |
|---|---|---|
| `orders` | One Employment Screening order for one applicant (legacy `packages`) | `company_id`, `created_by` → client_users or staff, `applicant_id`, `status` (invited / requested / ongoing / completed / cancelled), `form_template_version_id`, `requested_at` (day counter starts), `completed_at`, `client_reference`, `instructions`, `legacy_id` |
| `order_status_history` | Every status change | `order_id`, `from`, `to`, `actor`, `reason`, `created_at` |
| `order_searches` | Each product on an order | `order_id`, `product_id`, `status` (requested / ongoing / completed), `quantity`, `unit_price` snapshot, `assigned_to` → staff, `completed_at`, `completed_by` → staff, `billing_status` (unbilled / draft / invoiced / reopened_after_invoice / no_charge) |
| `applicants` | The person being screened | `company_id`, names, `date_of_birth`, `email`, `phone`, `country_code`, `national_id_type`, `national_id` (encrypted), `national_id_last4` |
| `applicant_invitations` | Secure, expiring form links | `order_id`, `token_hash`, `sent_to`, `expires_at`, `opened_at`, `revoked_at` |
| `applicant_entries` | Address, employment, education, reference, licence, MVR and custom entries | `order_id`, `section_key`, `data` JSON (current), `original_data` JSON (as submitted by the applicant), `entered_by_type/id`, soft delete |
| `form_progress` | Who completed each form page | `order_id`, `page_key`, `completed_by_type/id` (applicant / client / staff), `completed_at`, `ip_address` |
| `applicant_consents` | Signed consents | `order_id`, `consent_document_version_id`, `typed_name`, `signature_document_id`, `signed_at`, `ip_address`, `user_agent`, `on_behalf_by` (client or staff, with signed release) |
| `documents` | Every stored file (private disk, never public) | `owner_type/id`, `category` (applicant_id, signed_release, signature, report_upload, internal), `disk`, `path`, `original_name`, `mime`, `size`, `sha256`, `uploaded_by_type/id` |
| `search_results` | Findings for a search, or for each entry of a per-entry search | `order_search_id`, `applicant_entry_id` (nullable), `record_found`, `data` JSON (fields from `product_result_fields`), `state` (draft / final), `entered_by`, `updated_by`, soft delete |
| `notes` | Internal staff notes (never shown to clients) | `order_id`, `staff_user_id`, `body` |
| `messages` | Secure client ↔ Data At Ease messages | `order_id`, `author_type/id`, `body`, `read_at` |

## Parts 6–8: Reports, notifications, billing

| Table | Purpose | Key columns |
|---|---|---|
| `reports` | Generated and uploaded PDFs | `order_id`, `order_search_id` (null = full report), `source` (automatic / uploaded), `document_id`, `generated_at`, `withdrawn_at` (when reopened) |
| `notification_templates` | Editable email templates per event (optionally per client) | `event`, `company_id`, `subject`, `body` |
| `notification_log` | Emails sent | `event`, `recipient`, `subject`, `order_id`, `sent_at`, `status` |
| `invoices` | Invoices per client and period | `company_id`, `number` (sequential), `period_start/end`, `status` (draft / issued / paid / void), `issued_at`, `subtotal`, `tax`, `total`, `balance` |
| `invoice_lines` | Billed searches and fees | `invoice_id`, `order_search_id`, `description`, `quantity`, `unit_price`, `amount`, `reinvoice_of_line_id` (traces re-billing after reopen) |
| `third_party_fees` | Pass-through fees per search | `order_search_id`, `description`, `amount` |
| `payments`, `credit_notes` | Money received and corrections | `invoice_id`, `amount`, `received_at`, `method`, `reference` |

## Mapping from the legacy database (Part 10)

| Legacy | New |
|---|---|
| `users` | `client_users` (passwords re-hashed at first sign-in; legacy SHA-1 accepted once, then upgraded) |
| `admin_user` | `staff_users` |
| `company` | `companies` |
| `product` | `products` (+ requirements and result fields) |
| `pro_pack` | `bundles` |
| `packages` + `package_mail` + `adminform` | `orders` + `applicant_invitations` + `form_progress` |
| `registerapplicant` | `applicants` (SSN encrypted) |
| `applicationcurrentaddress`, `applicationpreviousaddress`, `applicantexp`, `education`, `applicantreferences`, `pro_licence`, `pro_mvr` | `applicant_entries` |
| `applicantsign`, `applicantstate`, `sendemail` | `applicant_consents`, entry data |
| `reportmainstate`, `reportstatus`, `package_status` | `orders.status`, `order_searches.status`, `order_status_history` |
| ~60 `*_ref` tables, `professional_ref`, `employment_ref`, `education_ref`, `pro_licence_ref`, `pro_mvr_ref` | `search_results` |
| `applicantdocs`, `up_docs`, `downloadreport` | `documents` (+ `reports`) |
| `discuss` | `orders.instructions` / `messages` |
| `thirpartyfees`, `invoice_*` | `third_party_fees`, `invoices`, `invoice_lines` |
| `login_table`, `otps` | `audit_logs` (history), not migrated |
