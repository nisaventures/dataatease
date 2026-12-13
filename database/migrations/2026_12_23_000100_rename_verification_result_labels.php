<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Verification result fields: "Discrepancy Found" becomes "Record Found",
 * "Verified with (Name and Title)" becomes "Verified By (Name and Title)" and
 * "Verified Details" becomes "Details". Only labels still holding the original
 * wording (in any capitalization) are renamed; stored results keep their keys.
 */
return new class extends Migration
{
    private const LABELS = [
        'discrepancy' => ['discrepancy found', 'Record Found'],
        'verified_by' => ['verified with (name and title)', 'Verified By (Name and Title)'],
        'details' => ['verified details', 'Details'],
    ];

    public function up(): void
    {
        foreach (self::LABELS as $key => [$old, $new]) {
            DB::table('product_result_fields')->where('key', $key)->whereRaw('LOWER(label) = ?', [$old])->update(['label' => $new]);
        }
    }

    public function down(): void
    {
        // Wording changes are not reversed.
    }
};
