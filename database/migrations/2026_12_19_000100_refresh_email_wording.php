<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Email wording: stored notification templates that still hold the earlier
 * default text get the new default. Templates a Super Admin rewrote are kept.
 * The welcome page of each form gets the same time estimate as the email
 * (about 5 minutes), in a new form version.
 */
return new class extends Migration
{
    public const PHRASES = [
        '{client}: reminder to complete your Employment Screening form' => '{client}: {applicant} – Reminder to complete your Employment Screening form',
        "This is a friendly reminder that {client} is waiting for your Employment Screening form.\n\nYour answers so far are saved. Use the button below to continue. The link works until {expires}." => "This is a friendly reminder that {client} is waiting for your Employment Screening form. It takes about 5 minutes to complete.\n\nUse the button below to open the form. The link is valid until {expires}.",
        'Payment reminder: invoice {number}' => 'Payment reminder: Invoice {number}',
        'If you have already paid, thank you and please ignore this message.' => 'If you have already paid, thank you, and please disregard this message.',
    ];

    public const FORM_PHRASES = [
        'It takes about 10 minutes.' => 'It takes about 5 minutes.',
    ];

    public function up(): void
    {
        $fix = fn (string $text) => strtr($text, self::PHRASES);
        $fixForm = fn (?string $text) => $text === null ? null : strtr($text, self::FORM_PHRASES);

        foreach (DB::table('form_templates')->pluck('id') as $formId) {
            $latest = DB::table('form_template_versions')->where('form_template_id', $formId)->orderByDesc('version')->first();
            if (! $latest) {
                continue;
            }
            $old = json_decode($latest->pages, true) ?: [];
            $pages = array_map(function ($page) use ($fixForm) {
                if (isset($page['body']) && is_string($page['body'])) {
                    $page['body'] = $fixForm($page['body']);
                }

                return $page;
            }, $old);
            if ($pages !== $old) {
                DB::table('form_template_versions')->insert([
                    'form_template_id' => $formId, 'version' => $latest->version + 1,
                    'pages' => json_encode($pages), 'change_note' => 'Wording: the form takes about 5 minutes.', 'published_at' => now(),
                ]);
            }
        }
        foreach (DB::table('form_pages')->get(['id', 'body']) as $page) {
            if ($fixForm($page->body) !== $page->body) {
                DB::table('form_pages')->where('id', $page->id)->update(['body' => $fixForm($page->body)]);
            }
        }

        foreach (DB::table('notification_templates')->get(['id', 'subject', 'body']) as $row) {
            if ($fix($row->subject) !== $row->subject || $fix($row->body) !== $row->body) {
                DB::table('notification_templates')->where('id', $row->id)
                    ->update(['subject' => $fix($row->subject), 'body' => $fix($row->body), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Wording changes are not reversed.
    }
};
