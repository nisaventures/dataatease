<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Time off requested by Data At Ease staff and reviewed by the Owner (Staff Quality > Time Off). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('time_off_requests')) {
            return;
        }
        Schema::create('time_off_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_user_id')->constrained('staff_users')->cascadeOnDelete();
            $table->string('type', 20);                  // vacation, sick, personal, bereavement, unpaid, other
            $table->date('start_date');
            $table->date('end_date');
            $table->string('duration', 20)->default('full_day'); // full_day, half_day_am, half_day_pm
            $table->decimal('days', 5, 1)->default(0);  // working days taken (weekends and holidays excluded)
            $table->text('reason')->nullable();
            $table->string('status', 20)->default('pending'); // pending, approved, rejected, canceled
            $table->foreignId('reviewed_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->index(['staff_user_id', 'start_date']);
            $table->index(['status', 'start_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_off_requests');
    }
};
