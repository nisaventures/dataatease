<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sales outreach (round 26): companies Data At Ease has reached out to, and each
 * contact attempt with the person, email, phone, a link (LinkedIn etc.) and a note.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_leads', function (Blueprint $table) {
            $table->id();
            $table->string('company_name');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamp('last_contact_at')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
            $table->index('company_name');
        });

        Schema::create('sales_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_lead_id')->constrained('sales_leads')->cascadeOnDelete();
            $table->string('person_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('link', 500)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('staff_user_id')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['sales_lead_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_contacts');
        Schema::dropIfExists('sales_leads');
    }
};
