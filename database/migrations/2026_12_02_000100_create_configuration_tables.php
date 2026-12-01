<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Part 2 – Configuration Studio: products, consents, prices, bundles,
 * applicant form templates and the holiday calendar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consent_documents', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();          // e.g. fcra_disclosure
            $table->string('title');
            $table->string('jurisdiction', 40)->default('US'); // US, US-CA, GB, ...
            $table->boolean('requires_signature')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        // Immutable: each edit of a consent text is a new version.
        Schema::create('consent_document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consent_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->longText('body');
            $table->text('change_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['consent_document_id', 'version']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name');
            $table->string('category', 30)->default('other');
            $table->text('description')->nullable();
            $table->enum('status', ['draft', 'active', 'retired'])->default('draft');
            $table->boolean('per_entry')->default(false);        // one result per applicant entry (e.g. each employer)
            $table->unsignedSmallInteger('turnaround_days')->nullable(); // internal only, never shown to clients
            $table->string('source_url', 500)->nullable();        // official search source for staff
            $table->decimal('standard_price', 10, 2)->nullable();
            $table->char('currency', 3)->default('USD');
            $table->unsignedSmallInteger('sort')->default(1000);
            $table->unsignedBigInteger('legacy_id')->nullable()->index(); // product.product_id in the old system
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'category']);
        });

        Schema::create('product_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('section_key', 40);
            $table->unsignedSmallInteger('min_entries')->default(1);
            $table->unsignedSmallInteger('max_entries')->nullable();
            $table->unsignedSmallInteger('years_history')->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'section_key']);
        });

        Schema::create('product_result_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('key', 60);
            $table->string('label');
            $table->string('type', 20)->default('text');
            $table->json('options')->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('is_record_flag')->default(false); // "record found" drives the red flag
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['product_id', 'key']);
        });

        Schema::create('consent_document_product', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('consent_document_id')->constrained()->cascadeOnDelete();
            $table->primary(['product_id', 'consent_document_id']);
        });

        // Client-specific prices (standard price lives on products).
        Schema::create('client_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('unit_price', 10, 2);
            $table->timestamps();
            $table->unique(['company_id', 'product_id']);
        });

        Schema::create('bundles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('bundle_price', 10, 2)->nullable(); // optional fixed price for the bundle
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('legacy_id')->nullable()->index(); // pro_pack.pro_pack_id
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('bundle_product', function (Blueprint $table) {
            $table->foreignId('bundle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->primary(['bundle_id', 'product_id']);
        });

        Schema::create('form_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->char('country_code', 2)->default('US');
            $table->string('state', 60)->nullable();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete(); // client-specific template
            $table->boolean('is_default')->default(false);  // default for its country
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->foreign('country_code')->references('code')->on('countries');
        });

        // Draft pages being edited; publishing snapshots them into a version.
        Schema::create('form_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_template_id')->constrained()->cascadeOnDelete();
            $table->string('key', 60);
            $table->string('type', 30);
            $table->string('title');
            $table->longText('body')->nullable();
            $table->string('section_key', 40)->nullable();
            $table->foreignId('consent_document_id')->nullable()->constrained()->nullOnDelete();
            $table->json('settings')->nullable();
            $table->boolean('applicant_only')->default(false);
            $table->boolean('is_required')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['form_template_id', 'key']);
        });

        Schema::create('form_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_template_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('pages');                 // full snapshot incl. consent text versions
            $table->text('change_note')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamp('published_at')->useCurrent();
            $table->unique(['form_template_id', 'version']);
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['holidays', 'form_template_versions', 'form_pages', 'form_templates', 'bundle_product', 'bundles',
            'client_prices', 'consent_document_product', 'product_result_fields', 'product_requirements', 'products',
            'consent_document_versions', 'consent_documents'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
