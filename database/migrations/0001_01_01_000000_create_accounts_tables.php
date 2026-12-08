<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Core account tables.
 *
 * Data At Ease staff (Operations Console / "Super Admin") and client users
 * (Client Portal) are deliberately stored in separate tables and signed in
 * through separate guards, so a client session can never be accepted by the
 * Operations Console (a defect in the legacy system).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('countries', function (Blueprint $table) {
            $table->char('code', 2)->primary();          // ISO 3166-1 alpha-2
            $table->string('name', 120);
            $table->string('phone_prefix', 8)->nullable();
            $table->unsignedSmallInteger('sort_priority')->default(1000); // lower = higher in lists (US = 0)
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('staff_users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone', 40)->nullable();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->text('two_factor_secret')->nullable();          // encrypted
            $table->text('two_factor_recovery_codes')->nullable();  // encrypted
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->timestamp('password_changed_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('city', 120)->nullable();
            $table->string('state', 120)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->char('country_code', 2)->default('US');
            $table->string('tax_id', 60)->nullable();
            $table->enum('status', ['active', 'suspended', 'closed'])->default('active');
            $table->unsignedSmallInteger('max_users')->default(3);
            $table->boolean('require_two_factor')->default(false);
            $table->json('settings')->nullable();   // notification and portal preferences (Client Settings workspace)
            $table->unsignedBigInteger('legacy_id')->nullable()->index(); // company.coid in the old system (migration)
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('country_code')->references('code')->on('countries');
            $table->index('status');
        });

        Schema::create('client_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone', 40)->nullable();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->timestamp('password_changed_at')->nullable();
            $table->unsignedBigInteger('legacy_id')->nullable()->index(); // users.uid in the old system
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'is_active']);
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('staff_password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('staff_password_reset_tokens');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('client_users');
        Schema::dropIfExists('companies');
        Schema::dropIfExists('staff_users');
        Schema::dropIfExists('countries');
    }
};
