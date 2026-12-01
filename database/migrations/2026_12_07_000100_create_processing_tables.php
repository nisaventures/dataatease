<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Part 5 – Operations processing: findings per search (or per applicant
 * entry), staff attribution, verification attempts, internal notes,
 * assignment, third-party fees and reopen tracking.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('assigned_to')->nullable()->after('fill_mode')->constrained('staff_users')->nullOnDelete();
            $table->timestamp('ongoing_at')->nullable()->after('requested_at');
            $table->unsignedSmallInteger('reopen_count')->default(0)->after('completed_at');
        });

        Schema::table('order_searches', function (Blueprint $table) {
            $table->boolean('record_found')->nullable()->after('status');      // any final finding flagged "record found"
            $table->decimal('third_party_fee', 10, 2)->nullable()->after('unit_price');
            $table->string('third_party_note')->nullable()->after('third_party_fee');
            $table->timestamp('started_at')->nullable()->after('assigned_to');
            $table->unsignedSmallInteger('reopen_count')->default(0)->after('completed_by');
        });

        Schema::create('search_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_search_id')->constrained()->cascadeOnDelete();
            $table->foreignId('applicant_entry_id')->nullable()->constrained()->nullOnDelete(); // per-entry products
            $table->text('data');                         // encrypted JSON: values keyed by result field
            $table->text('labels')->nullable();           // encrypted JSON: field labels at the time of entry
            $table->boolean('record_found')->nullable();
            $table->enum('state', ['draft', 'final'])->default('draft');
            $table->foreignId('entered_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamp('finalised_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['order_search_id', 'applicant_entry_id']);
        });

        // Super Admin-only attribution: who did what on each search, when (OP-23a).
        Schema::create('search_activity', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_search_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40);                 // entered, saved_ongoing, completed, edited, deleted, reopened, ...
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        // Verification contact attempts (OP-15).
        Schema::create('search_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_search_id')->constrained()->cascadeOnDelete();
            $table->foreignId('applicant_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('staff_user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method', 20);                 // phone, email, fax, web, mail, other
            $table->string('contact')->nullable();        // who / which number or address
            $table->string('outcome', 30);                // reached, left_message, no_answer, wrong_number, sent, refused, other
            $table->text('note')->nullable();
            $table->timestamp('attempted_at');
            $table->timestamps();
        });

        // Internal notes: never visible to clients (OP-06).
        Schema::create('case_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('case_notes');
        Schema::dropIfExists('search_attempts');
        Schema::dropIfExists('search_activity');
        Schema::dropIfExists('search_results');
        Schema::table('order_searches', fn (Blueprint $t) => $t->dropColumn(['record_found', 'third_party_fee', 'third_party_note', 'started_at', 'reopen_count']));
        Schema::table('orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('assigned_to');
            $t->dropColumn(['ongoing_at', 'reopen_count']);
        });
    }
};
