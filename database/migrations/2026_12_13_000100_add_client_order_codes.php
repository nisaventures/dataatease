<?php

use App\Models\Company;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shorter Order IDs: DAE-{client letter}-{number}, e.g. DAE-A-17.
 *
 * Each client gets a letter code from its client number (1 = A, 2 = B, …,
 * 26 = Z, 27 = AA) that never changes, and its own running order number.
 * Existing orders are renumbered per client in the order they were placed
 * (orders imported from the previous system keep their DAE-OLD-… number).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('order_code', 6)->nullable()->unique()->after('name');
            $table->unsignedInteger('next_order_number')->default(1)->after('order_code');
        });

        foreach (DB::table('companies')->orderBy('id')->pluck('id') as $id) {
            $code = Company::codeFor($id);
            $n = 0;
            foreach (DB::table('orders')->where('company_id', $id)->where('reference', 'not like', 'DAE-OLD-%')->orderBy('id')->pluck('id') as $orderId) {
                DB::table('orders')->where('id', $orderId)->update(['reference' => 'DAE-'.$code.'-'.(++$n)]);
            }
            DB::table('companies')->where('id', $id)->update(['order_code' => $code, 'next_order_number' => $n + 1]);
        }
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropUnique(['order_code']);
            $table->dropColumn(['order_code', 'next_order_number']);
        });
    }
};
