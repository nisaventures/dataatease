<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staff choose per file whether the client sees it (round 25). Empty = the default for
 * the file's type (Document::HIDDEN_FROM_CLIENTS); 1 = shown; 0 = hidden.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->boolean('client_visible')->nullable()->after('category');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('client_visible');
        });
    }
};
