<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each user's light/dark appearance, remembered across devices and sessions. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['staff_users', 'client_users'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('theme', 10)->nullable()->after('is_active'); // light | dark | null (not chosen yet)
            });
        }
    }

    public function down(): void
    {
        foreach (['staff_users', 'client_users'] as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->dropColumn('theme'));
        }
    }
};
