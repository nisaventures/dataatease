<?php

use App\Support\ConsentWording;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Round 24: the authorization the applicant signs gets the wording Data At Ease supplied,
 * as a new version (earlier signatures keep the version they signed). {applicant} and
 * {company} are filled in on screen and in the signed PDF.
 */
return new class extends Migration
{
    public function up(): void
    {
        $doc = DB::table('consent_documents')->where('key', 'fcra_authorization')->first();
        if (! $doc) {
            return;
        }
        DB::table('consent_documents')->where('id', $doc->id)->update(['title' => ConsentWording::AUTHORIZATION_TITLE, 'updated_at' => now()]);
        $latest = DB::table('consent_document_versions')->where('consent_document_id', $doc->id)->orderByDesc('version')->first();
        if ($latest && $latest->body === ConsentWording::AUTHORIZATION) {
            return;
        }
        DB::table('consent_document_versions')->insert([
            'consent_document_id' => $doc->id,
            'version' => ($latest->version ?? 0) + 1,
            'body' => ConsentWording::AUTHORIZATION,
            'change_note' => 'Round 24: wording supplied by Data At Ease.',
            'created_at' => now(),
        ]);
    }

    public function down(): void
    {
        $id = DB::table('consent_documents')->where('key', 'fcra_authorization')->value('id');
        DB::table('consent_document_versions')->where('consent_document_id', $id)->where('change_note', 'Round 24: wording supplied by Data At Ease.')->delete();
    }
};
