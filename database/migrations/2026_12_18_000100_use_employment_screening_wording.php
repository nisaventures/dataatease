<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Wording: the service is called "Employment Screening" (never "background
 * check" or "background screening"). Applies to texts stored in the database.
 *
 * As with earlier wording changes, consent texts are never edited in place: a
 * changed consent gets a new version, and each published form that shows it
 * gets a new version. Signed consents keep the exact version the applicant
 * accepted. strtr() replaces the longest matching phrase first.
 */
return new class extends Migration
{
    public const PHRASES = [
        'Data At Ease – Background Screening' => 'Data At Ease – Employment Screening Services',
        'Employment background screening' => 'Employment Screening Services',
        'an employment background check for' => 'an Employment Screening (employment verification) for',
        'an education background check for' => 'an Employment Screening (education verification) for',
        'complete a background screening for' => 'complete an Employment Screening for',
        'Disclosure regarding background investigation' => 'Disclosure regarding Employment Screening',
        'Authorization of background investigation' => 'Authorization of Employment Screening',
        'conduct a background check' => 'conduct an Employment Screening',
        'a background check' => 'an Employment Screening',
        'a background screening' => 'an Employment Screening',
        'a background investigation' => 'an Employment Screening',
        'Background report ready:' => 'Employment Screening report ready:',
        'background checks' => 'Employment Screenings',
        'Background checks' => 'Employment Screenings',
        'background check' => 'Employment Screening',
        'Background check' => 'Employment Screening',
        'background screening' => 'Employment Screening',
        'Background screening' => 'Employment Screening',
        'background investigation' => 'Employment Screening',
        'Background investigation' => 'Employment Screening',
        'background report' => 'Employment Screening report',
        'Background report' => 'Employment Screening report',
    ];

    private const NOTE = 'Wording: "Employment Screening" instead of "background check".';

    public function up(): void
    {
        $fix = fn (?string $text) => $text === null ? null : strtr($text, self::PHRASES);
        $fixAll = function ($value) use (&$fixAll, $fix) {
            if (is_string($value)) {
                return $fix($value);
            }

            return is_array($value) ? array_map($fixAll, $value) : $value;
        };
        $now = now();

        DB::transaction(function () use ($fix, $fixAll, $now) {
            // 1. Consent titles, and a new consent version where the current text changes.
            $newVersions = [];
            foreach (DB::table('consent_documents')->get(['id', 'title']) as $document) {
                if ($fix($document->title) !== $document->title) {
                    DB::table('consent_documents')->where('id', $document->id)->update(['title' => $fix($document->title), 'updated_at' => $now]);
                }
                $current = DB::table('consent_document_versions')->where('consent_document_id', $document->id)->orderByDesc('version')->first();
                if (! $current || $fix($current->body) === $current->body) {
                    continue;
                }
                $id = DB::table('consent_document_versions')->insertGetId([
                    'consent_document_id' => $document->id, 'version' => $current->version + 1,
                    'body' => $fix($current->body), 'change_note' => self::NOTE, 'created_at' => $now,
                ]);
                $newVersions[$document->id] = ['version_id' => $id, 'version' => $current->version + 1, 'body' => $fix($current->body)];
            }

            // 2. Published forms: a new version with the new wording (page texts and consent titles or texts).
            foreach (DB::table('form_templates')->pluck('id') as $formId) {
                $latest = DB::table('form_template_versions')->where('form_template_id', $formId)->orderByDesc('version')->first();
                if (! $latest) {
                    continue;
                }
                $old = json_decode($latest->pages, true) ?: [];
                $pages = [];
                foreach ($old as $page) {
                    $documentId = $page['consent_document_id'] ?? null;
                    if ($documentId && isset($newVersions[$documentId], $page['consent'])) {
                        $page['consent'] = array_merge($page['consent'], $newVersions[$documentId]);
                    }
                    foreach (['title', 'body'] as $key) {
                        if (isset($page[$key]) && is_string($page[$key])) {
                            $page[$key] = $fix($page[$key]);
                        }
                    }
                    if (isset($page['consent']) && is_array($page['consent'])) {
                        $page['consent'] = $fixAll($page['consent']);
                    }
                    $pages[] = $page;
                }
                if ($pages !== $old) {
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
        });
    }

    public function down(): void
    {
        // Wording changes are not reversed; earlier consent and form versions stay on record.
    }
};
