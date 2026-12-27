<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1. Each search's record flag field says which answer needs review
 *    (flag_when: "yes" in criminal and other record searches, "no" in
 *    verifications, where a record not found means it could not be verified).
 * 2. Result form layout per search: standard grid or one question per row.
 * 3. Professional Reference: the questions from the previous system replace
 *    the generic verification fields (findings already saved keep their own
 *    labels and values). Only done while the default fields are still there.
 */
return new class extends Migration
{
    public const REFERENCE_QUESTIONS = [
        ['verified', 'Reference Verified', 'yes_no', true, true],
        ['verified_by', 'Verified By', 'text', false, false],
        ['verified_on', 'Verified On', 'date', false, false],
        ['title', 'Job Title', 'text', false, false],
        ['works_at', 'Where did you work with the applicant?', 'text', false, false],
        ['known_for', 'How long have you known the applicant?', 'text', false, false],
        ['responsibilities', "Describe the responsibilities of the applicant's position.", 'textarea', false, false],
        ['attendance', "How was the applicant's attendance?", 'text', false, false],
        ['on_time', 'Was the applicant on time and dependable?', 'text', false, false],
        ['improve', "What would you consider to be the applicant's areas for improvement?", 'textarea', false, false],
        ['strengths', "What would you consider to be the applicant's three greatest strengths?", 'textarea', false, false],
        ['nature', "How would you describe the applicant's nature and personality?", 'textarea', false, false],
        ['stress', 'How does the applicant handle stress and pressure?', 'text', false, false],
        ['discipline', 'Was the applicant ever disciplined? If so, please explain.', 'textarea', false, false],
        ['promote', 'Would you recommend the applicant for promotion?', 'text', false, false],
        ['leaving', "What was the applicant's reason for leaving?", 'text', false, false],
        ['rehire', 'Would you rehire the applicant?', 'text', false, false],
        ['comment', 'Comment', 'textarea', false, false],
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('product_result_fields', 'flag_when')) {
            Schema::table('product_result_fields', fn (Blueprint $t) => $t->string('flag_when', 3)->default('yes')->after('is_record_flag'));
        }
        if (! Schema::hasColumn('products', 'result_layout')) {
            Schema::table('products', fn (Blueprint $t) => $t->string('result_layout', 20)->default('standard')->after('per_entry'));
        }

        DB::transaction(function () {
            // Verifications: "Record Found: No" (could not be verified) is what needs review.
            $verifications = DB::table('products')->where('category', 'verification')->pluck('id');
            DB::table('product_result_fields')->whereIn('product_id', $verifications)->where('is_record_flag', true)->update(['flag_when' => 'no']);

            $reference = DB::table('products')->where('code', 'professional_reference_check')->value('id')
                ?? DB::table('products')->where('category', 'verification')->where('name', 'like', 'Professional Reference%')->orderBy('id')->value('id');
            $hasDefaults = $reference && DB::table('product_result_fields')->where('product_id', $reference)->where('key', 'discrepancy')->exists()
                && ! DB::table('product_result_fields')->where('product_id', $reference)->where('key', 'verified')->exists();
            if (! $hasDefaults) {
                return;
            }

            DB::table('products')->where('id', $reference)->update(['result_layout' => 'questions']);
            DB::table('product_result_fields')->where('product_id', $reference)->whereIn('key', ['outcome', 'discrepancy', 'details'])->delete();
            $now = now();
            foreach (self::REFERENCE_QUESTIONS as $i => [$key, $label, $type, $required, $flag]) {
                $values = ['label' => $label, 'type' => $type, 'options' => null, 'is_required' => $required, 'is_record_flag' => $flag,
                    'flag_when' => $flag ? 'no' : 'yes', 'sort' => ($i + 1) * 10, 'updated_at' => $now];
                DB::table('product_result_fields')->where('product_id', $reference)->where('key', $key)->exists()
                    ? DB::table('product_result_fields')->where('product_id', $reference)->where('key', $key)->update($values)
                    : DB::table('product_result_fields')->insert($values + ['product_id' => $reference, 'key' => $key, 'created_at' => $now]);
            }
        });
    }

    public function down(): void
    {
        // Fields are not restored; the columns stay.
    }
};
