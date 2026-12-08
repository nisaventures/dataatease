<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Part 9 – Dashboards & Activity Explorer.
 *
 *  - audit_logs gains the case it belongs to (order, search, search type,
 *    applicant) so the Activity Explorer can filter by them (OP-23b).
 *    Existing rows are filled in from the records they point to.
 *  - saved_views: each user's saved filters for list pages (Section 13).
 *  - result_templates: standard wording for findings (Section 13).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('order_id')->nullable()->after('company_id');
            $table->unsignedBigInteger('order_search_id')->nullable()->after('order_id');
            $table->unsignedBigInteger('product_id')->nullable()->after('order_search_id');
            $table->unsignedBigInteger('applicant_id')->nullable()->after('product_id');
            $table->index(['order_id', 'created_at']);
            $table->index('product_id');
            $table->index('applicant_id');
        });

        // Fill in the case context of existing audit rows.
        DB::table('audit_logs')->where('auditable_type', 'order')->update(['order_id' => DB::raw('auditable_id')]);
        DB::table('audit_logs')->where('auditable_type', 'order_search')->update(['order_search_id' => DB::raw('auditable_id')]);
        DB::table('audit_logs')->where('auditable_type', 'applicant')->update(['applicant_id' => DB::raw('auditable_id')]);
        DB::table('audit_logs')->where('auditable_type', 'product')->update(['product_id' => DB::raw('auditable_id')]);

        foreach (['applicant_entry' => 'applicant_entries', 'applicant_consent' => 'applicant_consents', 'applicant_invitation' => 'applicant_invitations',
            'order_message' => 'order_messages', 'case_note' => 'case_notes', 'invoice_line' => 'invoice_lines'] as $type => $table) {
            DB::update("update audit_logs set order_id = (select t.order_id from {$table} t where t.id = audit_logs.auditable_id) where auditable_type = ?", [$type]);
        }
        foreach (['search_result' => 'search_results', 'search_attempt' => 'search_attempts', 'invoice_line' => 'invoice_lines'] as $type => $table) {
            DB::update("update audit_logs set order_search_id = (select t.order_search_id from {$table} t where t.id = audit_logs.auditable_id) where auditable_type = ?", [$type]);
        }
        DB::update("update audit_logs set order_id = (select d.owner_id from documents d where d.id = audit_logs.auditable_id and d.owner_type = 'order') where auditable_type = 'document' and order_id is null");
        DB::update("update audit_logs set order_search_id = (select d.owner_id from documents d where d.id = audit_logs.auditable_id and d.owner_type = 'order_search') where auditable_type = 'document' and order_search_id is null");
        DB::update('update audit_logs set product_id = (select s.product_id from order_searches s where s.id = audit_logs.order_search_id), order_id = (select s.order_id from order_searches s where s.id = audit_logs.order_search_id) where order_search_id is not null');
        DB::update('update audit_logs set applicant_id = (select o.applicant_id from orders o where o.id = audit_logs.order_id) where order_id is not null and applicant_id is null');

        Schema::create('saved_views', function (Blueprint $table) {
            $table->id();
            $table->string('user_type', 20);              // staff_user | client_user
            $table->unsignedBigInteger('user_id');
            $table->string('page', 40);                   // cases, activity, portal-orders, ...
            $table->string('name', 60);
            $table->text('query');                        // the list's query string
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->index(['user_type', 'user_id', 'page']);
        });

        Schema::create('result_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete(); // null = every search type
            $table->string('title', 80);
            $table->text('body');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamps();
        });

        // Starter wording for every search type; Data At Ease edits or replaces it under Result wording.
        $now = now();
        DB::table('result_templates')->insert([
            ['title' => 'No record found', 'body' => 'No records were found for the applicant in the sources searched.', 'sort' => 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['title' => 'Record found', 'body' => 'A record was found. The details are listed below.', 'sort' => 2, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['title' => 'Unable to verify', 'body' => 'We were unable to verify this information after reasonable attempts. The attempts made are listed below.', 'sort' => 3, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('result_templates');
        Schema::dropIfExists('saved_views');
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['order_id', 'created_at']);
            $table->dropIndex(['product_id']);
            $table->dropIndex(['applicant_id']);
            $table->dropColumn(['order_id', 'order_search_id', 'product_id', 'applicant_id']);
        });
    }
};
