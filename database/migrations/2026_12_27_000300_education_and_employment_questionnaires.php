<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Education and Employment Verification get the questions from the previous
 * system in place of the generic verification fields (Outcome, Record Found,
 * Verified By, Details), with the one-question-per-row layout. Findings
 * already saved keep their own labels and values. Only done while a search
 * still has the default fields.
 */
return new class extends Migration
{
    public const EDUCATION = [
        ['attended', 'Did the applicant attend this school?', 'yes_no', true, true],
        ['graduation_verified', 'Was graduation verified?', 'yes_no', false, true],
        ['graduation_date', 'Graduation Date', 'date', false, false],
        ['degree_type', 'Type of Degree', 'text', false, false],
        ['major', 'Major', 'text', false, false],
        ['method', 'Method of Verification', 'text', false, false],
        ['completed_on', 'Completion Date', 'date', false, false],
        ['comment', 'Comment', 'textarea', false, false],
    ];

    public const EMPLOYMENT = [
        ['was_employed', 'Was the applicant employed here?', 'yes_no', true, true],
        ['obtained_from', 'Verification Obtained From', 'text', false, false],
        ['start', 'Start Date', 'date', false, false],
        ['end', 'End Date', 'end_date', false, false],
        ['position', 'Position', 'text', false, false],
        ['method', 'Method of Verification', 'text', false, false],
        ['completed_on', 'Completion Date', 'date', false, false],
        ['comment', 'Comment', 'textarea', false, false],
    ];

    public function up(): void
    {
        DB::transaction(function () {
            $this->replace('education_verification', 'Education Verification%', 'attended', self::EDUCATION);
            $this->replace('employment_verification', 'Employment Verification%', 'was_employed', self::EMPLOYMENT);
        });
    }

    private function replace(string $code, string $name, string $marker, array $questions): void
    {
        $product = DB::table('products')->where('code', $code)->value('id')
            ?? DB::table('products')->where('category', 'verification')->where('name', 'like', $name)->orderBy('id')->value('id');
        $fields = fn () => DB::table('product_result_fields')->where('product_id', $product);
        if (! $product || ! $fields()->where('key', 'discrepancy')->exists() || $fields()->where('key', $marker)->exists()) {
            return;
        }

        DB::table('products')->where('id', $product)->update(['result_layout' => 'questions']);
        $fields()->whereIn('key', ['outcome', 'discrepancy', 'verified_by', 'details'])->delete();
        $now = now();
        foreach ($questions as $i => [$key, $label, $type, $required, $flag]) {
            $values = ['label' => $label, 'type' => $type, 'options' => null, 'is_required' => $required, 'is_record_flag' => $flag,
                'flag_when' => $flag ? 'no' : 'yes', 'sort' => ($i + 1) * 10, 'updated_at' => $now];
            $fields()->where('key', $key)->exists()
                ? $fields()->where('key', $key)->update($values)
                : DB::table('product_result_fields')->insert($values + ['product_id' => $product, 'key' => $key, 'created_at' => $now]);
        }
    }

    public function down(): void
    {
        // Fields are not restored.
    }
};
