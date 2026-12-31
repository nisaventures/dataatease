<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Support\Str;

/** Plain-language names for audit events and record types, and the action groups of the Activity Explorer (OP-23b). */
final class ActivityLabels
{
    /** Action groups offered as filters; an event not listed here falls under "Other". */
    public const GROUPS = [
        'additions' => ['Additions', ['created', 'restored', 'order_placed', 'searches_added', 'user_invited', 'user_created_with_password', 'role_created', 'report_uploaded', 'document_uploaded', 'release_signed_on_screen', 'invoice_draft_created', 'credit_note_drafted']],
        'edits' => ['Edits', ['updated', 'applicant_information_changed', 'report_corrected', 'report_edited', 'role_changed', 'role_permissions_changed', 'case_assigned', 'form_page_completed']],
        'deletions' => ['Deletions', ['deleted', 'force_deleted', 'search_removed', 'report_upload_removed']],
        'status' => ['Status changes', ['status_changed', 'invoice_issued', 'form_submitted']],
        'views' => ['Views, downloads and exports', ['report_downloaded', 'document_downloaded', 'authorization_downloaded', 'invoice_downloaded', 'statement_downloaded', 'national_id_viewed', 'orders_exported', 'activity_exported', 'insights_exported', 'client_portal_previewed', 'release_form_printed']],
        'security' => ['Sign-in and security', ['login', 'login_failed', 'login_locked_out', 'logout', 'two_factor_enabled', 'two_factor_policy_changed', 'two_factor_failed', 'two_factor_reset', 'recovery_code_used', 'password_reset', 'password_reset_sent', 'password_set_by_staff', 'invitation_sent', 'impersonation_started', 'impersonation_ended']],
        'messages' => ['Emails and invitations', ['verification_email_sent', 'candidate_email_sent', 'document_request_sent', 'document_request_opened', 'documents_received', 'document_shared', 'client_document_uploaded', 'applicant_email_changed', 'applicant_invited', 'applicant_reminded', 'invitation_opened', 'email_failed', 'test_email_sent', 'invoice_overdue_reminder']],
        'system' => ['System', ['database_updated', 'legacy_test_run', 'legacy_import', 'legacy_import_rolled_back']],
    ];

    private const EVENT_NAMES = [
        'created' => 'Added', 'updated' => 'Edited', 'deleted' => 'Deleted', 'force_deleted' => 'Permanently deleted', 'restored' => 'Restored',
        'status_changed' => 'Status changed', 'two_factor_policy_changed' => 'Two-step login settings changed', 'login' => 'Signed in', 'logout' => 'Signed out', 'login_failed' => 'Sign-in failed',
        'login_locked_out' => 'Locked out after failed sign-ins', 'national_id_viewed' => 'Viewed full SSN',
        'two_factor_enabled' => 'Two-step login set up', 'two_factor_failed' => 'Two-step code rejected', 'two_factor_reset' => 'Two-step login reset',
        'client_portal_previewed' => 'Viewed portal as client', 'database_updated' => 'Database updated',
        'verification_email_sent' => 'Verification email sent', 'candidate_email_sent' => 'Email sent to the candidate', 'document_request_sent' => 'Upload link sent to the candidate', 'document_shared' => 'Document shared with the client', 'form_consents_updated' => 'Applicant form updated with new consent wording', 'client_document_uploaded' => 'Document uploaded by the client', 'document_request_opened' => 'Candidate opened the upload link', 'documents_received' => 'Documents received from the candidate', 'password_set_by_staff' => 'Password set by Data At Ease', 'user_created_with_password' => 'User added with a password set by Data At Ease', 'impersonation_started' => 'Data At Ease signed in as this user', 'impersonation_ended' => 'Data At Ease signed out of this user', 'legacy_test_run' => 'Data migration test run', 'legacy_import' => 'Data imported from previous system', 'legacy_import_rolled_back' => 'Data import rolled back', 'report_corrected' => 'Report corrected', 'report_edited' => 'Report edited',
    ];

    private const RECORD_NAMES = [
        'order' => 'Case', 'order_search' => 'Search', 'search_result' => 'Findings', 'search_attempt' => 'Contact attempt',
        'applicant_entry' => 'Applicant information', 'applicant_consent' => 'Signed consent', 'applicant_invitation' => 'Applicant invitation',
        'staff_user' => 'Staff user', 'client_user' => 'Client user', 'company' => 'Client', 'case_note' => 'Internal note',
        'order_message' => 'Message', 'invoice_line' => 'Invoice line', 'consent_document' => 'Consent text',
        'consent_document_version' => 'Consent text version', 'client_price' => 'Client price', 'bundle' => 'Package',
        'form_template' => 'Form template', 'form_template_version' => 'Form version', 'form_page' => 'Form page',
        'system_setting' => 'System setting', 'notification_template' => 'Email template', 'result_template' => 'Result wording', 'verification_template' => 'Email template', 'time_off_request' => 'Time off request', 'product_category' => 'Search category',
        'product_requirement' => 'Product requirement', 'product_result_field' => 'Result field',
        'sales_lead' => 'Sales company', 'sales_contact' => 'Sales entry',
    ];

    public static function event(string $event): string
    {
        return self::EVENT_NAMES[$event] ?? Str::ucfirst(str_replace('_', ' ', $event));
    }

    public static function record(?string $type): string
    {
        return $type ? (self::RECORD_NAMES[$type] ?? Str::ucfirst(str_replace('_', ' ', $type))) : '—';
    }

    /** @return list<string> */
    public static function eventsIn(string $group): array
    {
        if ($group === 'other') {
            return [];
        }

        return self::GROUPS[$group][1] ?? [];
    }

    public static function groupOf(string $event): string
    {
        foreach (self::GROUPS as $key => [, $events]) {
            if (in_array($event, $events, true)) {
                return $key;
            }
        }

        return 'other';
    }

    /** One-line summary of what changed, for lists and exports. */
    public static function summary(AuditLog $log, int $limit = 300): string
    {
        $old = $log->old_values ?? [];
        $new = $log->new_values ?? [];
        $parts = [];
        foreach (array_diff(array_unique(array_merge(array_keys($old), array_keys($new))), ['id', 'uuid', 'created_at', 'updated_at']) as $field) {
            $o = array_key_exists($field, $old) ? self::value($old[$field]) : null;
            $n = array_key_exists($field, $new) ? self::value($new[$field]) : null;
            $parts[] = $field.': '.($o !== null && $n !== null ? "{$o} → {$n}" : ($n ?? $o));
        }

        return Str::limit(implode('; ', $parts), $limit);
    }

    private static function value(mixed $v): string
    {
        return match (true) {
            $v === null => '(empty)',
            is_bool($v) => $v ? 'yes' : 'no',
            is_scalar($v) => (string) $v,
            default => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };
    }
}
