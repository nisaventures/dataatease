<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Part 10 – Data migration from the legacy Data At Ease system.
 *
 *  - legacy_imports: one row per test run, import or rollback, with the
 *    reconciliation report (counts, problems, spot checks).
 *  - legacy_import_map: which new record came from which legacy row. Makes
 *    re-runs skip what is already imported and lets a whole import be
 *    rolled back.
 *  - client_users.imported_at: imported users have no usable password until
 *    they set one from their invitation link (Section 17).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_imports', function (Blueprint $table) {
            $table->id();
            $table->string('mode', 20);                      // dry_run | import
            $table->string('status', 20)->default('running'); // running | finished | failed | rolled_back
            $table->foreignId('started_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->json('options')->nullable();
            $table->json('counts')->nullable();               // entity => [legacy, imported, already, skipped]
            $table->longText('problems')->nullable();         // JSON list, capped
            $table->json('spot_checks')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('rolled_back_at')->nullable();
            $table->timestamps();
        });

        Schema::create('legacy_import_map', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legacy_import_id')->constrained()->cascadeOnDelete();
            $table->string('legacy_table', 60);
            $table->string('legacy_key', 60);
            $table->string('model_type', 40);
            $table->unsignedBigInteger('model_id');
            $table->unique(['legacy_table', 'legacy_key']);
            $table->index(['legacy_import_id', 'model_type']);
        });

        Schema::table('client_users', function (Blueprint $table) {
            $table->timestamp('imported_at')->nullable()->after('is_active');
        });

        // Consent text used for authorizations signed in the previous system.
        $now = now();
        $id = DB::table('consent_documents')->insertGetId([
            'key' => 'legacy_authorization', 'title' => 'Authorization signed in the previous system', 'jurisdiction' => 'US',
            'requires_signature' => true, 'is_active' => false, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('consent_document_versions')->insert([
            'consent_document_id' => $id, 'version' => 1, 'created_at' => $now,
            'change_note' => 'Created by the data migration',
            'body' => 'The applicant completed the disclosure, background investigation authorization and related notices in the previous Data At Ease system, which showed fixed wording that was not stored per applicant. The date, IP address, typed name and signature image recorded by that system are kept with this consent.',
        ]);
    }

    public function down(): void
    {
        $id = DB::table('consent_documents')->where('key', 'legacy_authorization')->value('id');
        if ($id && ! DB::table('applicant_consents')->whereIn('consent_document_version_id', DB::table('consent_document_versions')->where('consent_document_id', $id)->select('id'))->exists()) {
            DB::table('consent_document_versions')->where('consent_document_id', $id)->delete();
            DB::table('consent_documents')->where('id', $id)->delete();
        }
        Schema::table('client_users', fn (Blueprint $table) => $table->dropColumn('imported_at'));
        Schema::dropIfExists('legacy_import_map');
        Schema::dropIfExists('legacy_imports');
    }
};
