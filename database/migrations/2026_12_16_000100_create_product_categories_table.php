<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Search categories, edited by Super Admin (Clients & catalog > Search
 * categories). Products keep the category key; the name shown everywhere
 * comes from this table. System categories can be renamed but not deleted:
 * "verification" opens the verification screen when processing a search,
 * "drug" is used by the data migration and "other" is the fallback.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30)->unique();
            $table->string('name', 60)->unique();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        $now = now();
        $rows = [
            ['verification', 'Verifications', true], ['criminal', 'Criminal & civil records', false], ['sanctions', 'Sanctions & exclusions', false],
            ['registry', 'Registries & watch lists', false], ['identity', 'Identity & address', false], ['credit', 'Credit', false],
            ['drug', 'Drug testing', true], ['other', 'Other', true],
        ];
        DB::table('product_categories')->insert(array_map(fn ($row, $i) => [
            'key' => $row[0], 'name' => $row[1], 'sort' => ($i + 1) * 10, 'is_active' => true, 'is_system' => $row[2], 'created_at' => $now, 'updated_at' => $now,
        ], $rows, array_keys($rows)));
    }

    public function down(): void
    {
        Schema::dropIfExists('product_categories');
    }
};
