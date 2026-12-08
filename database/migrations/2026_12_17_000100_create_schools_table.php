<?php

use Database\Seeders\SchoolSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Built-in list of high schools, colleges and universities for the school
 * search on the Education page (see database/data/README.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('schools')) {
            Schema::create('schools', function (Blueprint $table) {
                $table->id();
                $table->string('kind', 12); // college, high_school
                $table->string('name');
                $table->string('city', 120)->nullable();
                $table->string('state', 120)->nullable();
                $table->char('country_code', 2);
                $table->string('search', 500); // lowercase "name city state" for matching
                $table->index('country_code');
            });
        }

        // Loading about 45,000 rows takes a few seconds; tests load it only when they need it.
        if (! app()->runningUnitTests()) {
            (new SchoolSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('schools');
    }
};
