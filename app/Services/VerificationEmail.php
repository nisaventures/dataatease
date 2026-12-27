<?php

namespace App\Services;

use App\Models\ApplicantEntry;
use App\Models\Order;
use App\Models\StaffUser;
use App\Models\SystemSetting;
use App\Models\VerificationTemplate;
use App\Services\Application\SectionSchema;
use App\Support\DateFormat;

/**
 * Fills a verification email template with a case's information. Placeholders
 * are written in braces, e.g. {applicant_name}. Applicant placeholders work in
 * every template; entry placeholders are the fields of the entry being
 * verified (employer, institution, …), so they depend on the template's kind.
 */
class VerificationEmail
{
    public const APPLICANT_PLACEHOLDERS = [
        'applicant_name' => 'Applicant Full Name', 'first_name' => 'First Name', 'middle_name' => 'Middle Name', 'last_name' => 'Last Name',
        'other_names' => 'Other Names Used', 'date_of_birth' => 'Date of Birth', 'ssn' => 'Full SSN / National ID', 'ssn_last4' => 'Last Four Digits of SSN',
        'email' => 'Applicant Email', 'phone' => 'Applicant Phone', 'address' => 'Current Address',
        'order_id' => 'Order ID', 'client' => 'Client Name', 'client_reference' => "Client's Own Reference",
        'staff_name' => 'Your Name', 'staff_email' => 'Your Email', 'today' => "Today's Date",
    ];

    /** Placeholders available for a template kind: applicant ones plus the entry's fields. */
    public static function placeholders(?string $section): array
    {
        $entry = [];
        foreach ($section ? [$section] : array_keys(VerificationTemplate::SECTIONS) as $s) {
            foreach ((new SectionSchema($s))->fields() as $key => $field) {
                $entry[$key] ??= $field['label'].($section ? '' : ' ('.VerificationTemplate::SECTIONS[$s].')');
            }
        }

        return ['Applicant and order' => self::APPLICANT_PLACEHOLDERS, 'Entry being verified' => $entry];
    }

    /** @return array{subject: string, body: string} */
    public function render(VerificationTemplate $template, Order $order, ?ApplicantEntry $entry, StaffUser $staff): array
    {
        $values = $this->values($order, $entry, $staff);
        // A value ending in a period ("Inc.") does not get a second one before a full stop.
        $fill = fn (string $text) => preg_replace_callback('/\{([a-z0-9_]+)\}(\.?)/', fn ($m) => array_key_exists($m[1], $values)
            ? $values[$m[1]].($m[2] !== '' && ! str_ends_with((string) $values[$m[1]], '.') ? '.' : '')
            : $m[0], $text);

        return ['subject' => $fill($template->subject), 'body' => $fill($template->body)];
    }

    /** @return array<string, string> */
    public function values(Order $order, ?ApplicantEntry $entry, StaffUser $staff): array
    {
        $a = $order->applicant;
        $address = $order->entries()->where('section_key', 'address')->first()?->data ?? [];
        $digits = preg_replace('/\D/', '', (string) $a->national_id);
        $values = [
            'applicant_name' => $a->fullName(), 'first_name' => $a->first_name, 'middle_name' => (string) $a->middle_name, 'last_name' => $a->last_name,
            'other_names' => (string) $a->other_names,
            'date_of_birth' => $a->date_of_birth ? DateFormat::display($a->date_of_birth) : '',
            'ssn' => $a->national_id_type === 'ssn' && strlen($digits) === 9 ? substr($digits, 0, 3).'-'.substr($digits, 3, 2).'-'.substr($digits, 5) : (string) $a->national_id,
            'ssn_last4' => (string) $a->national_id_last4,
            'email' => (string) $a->email, 'phone' => (string) $a->phone,
            'address' => collect([$address['line1'] ?? null, $address['line2'] ?? null, $address['city'] ?? null, trim(($address['state'] ?? '').' '.($address['postal_code'] ?? ''))])->filter()->implode(', '),
            'order_id' => $order->reference, 'client' => $order->company->name, 'client_reference' => (string) $order->client_reference,
            'staff_name' => $staff->name, 'staff_email' => $staff->email, 'today' => now()->appDate(),
        ];

        if (! $entry) {
            return $values; // entry placeholders stay as written, for staff to fill in
        }
        $schema = new SectionSchema($entry->section_key);
        foreach ($schema->fields() as $key => $field) {
            $v = $entry->data[$key] ?? null;
            $values[$key] = $v === null || $v === '' ? '' : $schema->display($key, $v);
        }
        if (($entry->data['is_current'] ?? null) === '1' && ($values['end'] ?? '') === '') {
            $values['end'] = 'present';
        }

        return $values;
    }

    /** Where replies go: the operations mailbox if set, otherwise the staff member. */
    public static function replyTo(StaffUser $staff): string
    {
        return SystemSetting::get('ops_mailbox') ?: $staff->email;
    }
}
