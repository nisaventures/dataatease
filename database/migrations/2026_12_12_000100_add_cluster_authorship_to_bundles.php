<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clusters (named groups of searches, stored as bundles) can now also be
 * created by the client's administrators in the Client Portal. Remember who
 * made each one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bundles', function (Blueprint $table) {
            $table->string('created_by_type', 40)->nullable()->after('is_active');
            $table->unsignedBigInteger('created_by_id')->nullable()->after('created_by_type');
        });
    }

    public function down(): void
    {
        Schema::table('bundles', fn (Blueprint $table) => $table->dropColumn(['created_by_type', 'created_by_id']));
    }
};
