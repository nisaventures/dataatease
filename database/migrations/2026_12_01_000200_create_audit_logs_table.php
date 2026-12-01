<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only audit history: who did what, when, from where, old and new
 * values and the reason. Feeds the Activity Explorer and per-search staff
 * attribution (requirements OP-23, OP-23a/b/c).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('actor_type', 20)->nullable();      // staff | client | applicant | system
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name')->nullable();           // snapshot, survives user deletion
            $table->string('event', 60);                        // created, updated, deleted, restored, login, login_failed, ...
            $table->string('auditable_type')->nullable();       // morph alias, e.g. company
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->unsignedBigInteger('company_id')->nullable(); // client scope, for filtering
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->text('reason')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('url', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['auditable_type', 'auditable_id']);
            $table->index(['actor_type', 'actor_id']);
            $table->index('company_id');
            $table->index(['event', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
