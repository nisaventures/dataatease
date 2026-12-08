<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Changes round 4: the company name is written "Data At Ease" (the logo is
 * unchanged) and stored wording follows American English.
 *
 * Consent texts are never edited in place: a changed consent gets a new
 * version, and each published form that shows it gets a new version that
 * points at it. Unpublished draft changes to forms are left as they are.
 * Signed consents keep the exact version the applicant accepted.
 */
return new class extends Migration
{
    /** Phrase => replacement, applied to stored texts. */
    public const PHRASES = [
        'Data@Ease' => 'Data At Ease',
        'by ticking the box below' => 'by checking the box below',
        'Please confirm the details below or correct them:' => 'Please confirm or correct the details below:',
        'Last 4 of SSN:' => 'Last four digits of SSN:',
        'You can simply reply to this email. Thank you for your help.' => 'You may simply reply to this email. Thank you for your assistance.',
        "Kind regards,\n" => "Best regards,\n",
    ];

    private const NOTE = 'Company name written as "Data At Ease"; American English wording.';

    public function up(): void
    {
        $fix = fn (?string $text) => $text === null ? null : strtr($text, self::PHRASES);
        $now = now();

        DB::transaction(function () use ($fix, $now) {
            // 1. Consent texts: a new version where the current wording changes.
            $newVersions = []; // consent_document_id => [id, version, body]
            foreach (DB::table('consent_documents')->pluck('id') as $documentId) {
                $current = DB::table('consent_document_versions')->where('consent_document_id', $documentId)->orderByDesc('version')->first();
                if (! $current || $fix($current->body) === $current->body) {
                    continue;
                }
                $id = DB::table('consent_document_versions')->insertGetId([
                    'consent_document_id' => $documentId, 'version' => $current->version + 1,
                    'body' => $fix($current->body), 'change_note' => self::NOTE, 'created_at' => $now,
                ]);
                $newVersions[$documentId] = ['version_id' => $id, 'version' => $current->version + 1, 'body' => $fix($current->body)];
            }

            // 2. Published forms: a new version showing the new consent wording.
            foreach (DB::table('form_templates')->pluck('id') as $formId) {
                $latest = DB::table('form_template_versions')->where('form_template_id', $formId)->orderByDesc('version')->first();
                if (! $latest) {
                    continue;
                }
                $pages = json_decode($latest->pages, true) ?: [];
                $changed = false;
                foreach ($pages as &$page) {
                    $documentId = $page['consent_document_id'] ?? null;
                    if ($documentId && isset($newVersions[$documentId], $page['consent'])) {
                        $page['consent'] = array_merge($page['consent'], $newVersions[$documentId]);
                        $changed = true;
                    }
                    foreach (['title', 'body'] as $key) {
                        if (isset($page[$key]) && is_string($page[$key]) && $fix($page[$key]) !== $page[$key]) {
                            $page[$key] = $fix($page[$key]);
                            $changed = true;
                        }
                    }
                }
                unset($page);
                if ($changed) {
                    DB::table('form_template_versions')->insert([
                        'form_template_id' => $formId, 'version' => $latest->version + 1,
                        'pages' => json_encode($pages), 'change_note' => self::NOTE, 'published_at' => $now,
                    ]);
                }
            }

            // Form pages (the editable draft).
            foreach (DB::table('form_pages')->get(['id', 'title', 'body']) as $page) {
                if ($fix($page->title) !== $page->title || $fix($page->body) !== $page->body) {
                    DB::table('form_pages')->where('id', $page->id)->update(['title' => $fix($page->title), 'body' => $fix($page->body)]);
                }
            }

            // 3. Email wording stored in the database.
            foreach (['verification_templates', 'notification_templates'] as $table) {
                foreach (DB::table($table)->get(['id', 'subject', 'body']) as $row) {
                    if ($fix($row->subject) !== $row->subject || $fix($row->body) !== $row->body) {
                        DB::table($table)->where('id', $row->id)->update(['subject' => $fix($row->subject), 'body' => $fix($row->body), 'updated_at' => $now]);
                    }
                }
            }

            // 4. Business name on invoices, if it was saved with the old spelling.
            $setting = DB::table('system_settings')->where('key', 'billing_profile')->first();
            if ($setting && $setting->value !== null && $fix($setting->value) !== $setting->value) {
                DB::table('system_settings')->where('id', $setting->id)->update(['value' => $fix($setting->value), 'updated_at' => $now]);
            }

            // 5. Product name in American spelling.
            DB::table('products')->where('name', 'Professional licence verification')->update(['name' => 'Professional license verification', 'updated_at' => $now]);
        });
    }

    public function down(): void
    {
        // Wording changes are not reversed; earlier consent and form versions stay on record.
    }
};
