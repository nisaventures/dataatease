<?php

use App\Models\OrderSearch;
use App\Models\SearchResult;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Verification findings saved before the "Record Found" question replaced
 * "Discrepancy found" hold the old meaning (No = no discrepancy). Their
 * Outcome answer says what happened, so Record Found is set from it: Yes when
 * the school, employer, reference or license was found (Verified, Verified
 * with discrepancy), No when it could not be verified. Runs from the app
 * (findings are encrypted), not from the SQL update file.
 */
return new class extends Migration
{
    public function up(): void
    {
        $products = DB::table('products')->where('category', 'verification')->pluck('id');
        $searchIds = DB::table('order_searches')->whereIn('product_id', $products)->pluck('id');
        $touched = [];

        SearchResult::query()->whereIn('order_search_id', $searchIds)->chunkById(200, function ($results) use (&$touched) {
            foreach ($results as $result) {
                $data = $result->data ?? [];
                $outcome = $data['outcome'] ?? null;
                if (! is_string($outcome) || $outcome === '') {
                    continue;
                }
                $found = str_starts_with(strtolower($outcome), 'verified') ? 'yes' : 'no';
                if (($data['discrepancy'] ?? null) === $found && $result->record_found === ($found === 'yes')) {
                    continue;
                }
                $data['discrepancy'] = $found;
                $result->forceFill(['data' => $data, 'record_found' => $found === 'yes'])->saveQuietly();
                $touched[$result->order_search_id] = true;
            }
        });

        foreach (array_keys($touched) as $id) {
            $flags = DB::table('search_results')->where('order_search_id', $id)->where('state', 'final')->pluck('record_found');
            OrderSearch::whereKey($id)->update(['record_found' => $flags->isEmpty() ? null : $flags->contains(true)]);
        }
    }

    public function down(): void
    {
        // Not reversed.
    }
};
