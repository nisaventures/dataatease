<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Part 3 – Applicant experience: orders, the applicant, their form answers,
 * consents, documents and secure invitation links. Columns holding personal
 * identifiers are encrypted by the models.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applicants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100);
            $table->string('other_names')->nullable();
            $table->string('email');
            $table->string('phone', 40)->nullable();
            $table->text('date_of_birth')->nullable();      // encrypted
            $table->char('id_country', 2)->nullable();
            $table->string('national_id_type', 20)->nullable(); // ssn, national_id
            $table->text('national_id')->nullable();        // encrypted
            $table->char('national_id_last4', 4)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'last_name']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('reference', 30)->unique();      // e.g. DAE-26-000123
            $table->foreignId('company_id')->constrained();
            $table->foreignId('applicant_id')->constrained();
            $table->nullableMorphs('created_by');
            $table->enum('status', ['invited', 'requested', 'ongoing', 'completed', 'cancelled'])->default('invited');
            $table->enum('fill_mode', ['applicant', 'client', 'staff'])->default('applicant');
            $table->foreignId('form_template_version_id')->constrained();
            $table->foreignId('bundle_id')->nullable()->constrained()->nullOnDelete();
            $table->string('client_reference', 100)->nullable();
            $table->text('instructions')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('requested_at')->nullable();   // business-day counter starts (Part 5)
            $table->timestamp('completed_at')->nullable();
            $table->unsignedBigInteger('legacy_id')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'status']);
        });

        Schema::create('order_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('from', 20)->nullable();
            $table->string('to', 20);
            $table->nullableMorphs('actor');
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('order_searches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->enum('status', ['requested', 'ongoing', 'completed'])->default('requested');
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->decimal('unit_price', 10, 2)->nullable(); // price snapshot when ordered
            $table->foreignId('assigned_to')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->string('billing_status', 30)->default('unbilled');
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['order_id', 'product_id']);
        });

        Schema::create('applicant_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();       // sha256 of the emailed token
            $table->string('sent_to');
            $table->timestamp('expires_at');
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->nullableMorphs('sent_by');
            $table->timestamps();
        });

        Schema::create('applicant_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('section_key', 40);
            $table->text('data');                           // encrypted JSON (current)
            $table->text('original_data')->nullable();      // encrypted JSON (as submitted by the applicant)
            $table->nullableMorphs('entered_by');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['order_id', 'section_key']);
        });

        Schema::create('form_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('page_key', 80);
            $table->nullableMorphs('completed_by');
            $table->string('completed_by_role', 20);        // applicant, client, staff
            $table->timestamp('completed_at');
            $table->string('ip_address', 45)->nullable();
            $table->unique(['order_id', 'page_key']);
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->morphs('owner');
            $table->string('category', 40);                 // applicant_id, signed_release, supporting, report_upload, internal
            $table->string('disk', 20)->default('local');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 120);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->nullableMorphs('uploaded_by');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('applicant_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('page_key', 80);
            $table->foreignId('consent_document_version_id')->constrained();
            $table->char('text_sha256', 64);                // hash of the exact text shown
            $table->string('typed_name')->nullable();       // e-signature
            $table->boolean('copy_requested')->default(false); // CA / MN / OK free copy request
            $table->foreignId('signature_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->nullableMorphs('on_behalf_by');         // client or staff with signed release
            $table->timestamp('signed_at');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->unique(['order_id', 'page_key']);
        });

        Schema::create('postal_codes', function (Blueprint $table) {
            $table->id();
            $table->char('country_code', 2);
            $table->string('postal_code', 20);
            $table->string('place', 120);
            $table->string('state_code', 10)->nullable();
            $table->string('state_name', 120)->nullable();
            $table->unique(['country_code', 'postal_code']);
        });
    }

    public function down(): void
    {
        foreach (['postal_codes', 'applicant_consents', 'documents', 'form_progress', 'applicant_entries',
            'applicant_invitations', 'order_searches', 'order_status_history', 'orders', 'applicants'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
