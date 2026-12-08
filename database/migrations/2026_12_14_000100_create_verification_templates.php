<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Verification email templates: ready-made emails to employers, schools,
 * references and licence boards, filled with the applicant's information
 * from a case and sent from the Operations Console.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verification_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('section', 40)->nullable();      // employment, education, reference, licence; null = any
            $table->string('subject', 255);
            $table->text('body');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamps();
        });

        $now = now();
        DB::table('verification_templates')->insert([
            [
                'name' => 'Employment verification request', 'section' => 'employment', 'sort' => 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                'subject' => 'Employment verification request – {applicant_name} ({order_id})',
                'body' => "Hello,\n\nData At Ease is conducting an Employment Screening (employment verification) for {applicant_name}, with their written authorization.\n\nPlease confirm or correct the details below:\n\nEmployee name: {applicant_name}\nDate of birth: {date_of_birth}\nLast four digits of SSN: {ssn_last4}\nEmployer: {employer}\nJob title: {position}\nDates of employment: {start} to {end}\n\nYou may simply reply to this email. Thank you for your assistance.\n\nBest regards,\n{staff_name}\nData At Ease – Employment Screening Services\nReference: {order_id}",
            ],
            [
                'name' => 'Education verification request', 'section' => 'education', 'sort' => 2, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                'subject' => 'Degree verification request – {applicant_name} ({order_id})',
                'body' => "Hello,\n\nData At Ease is conducting an Employment Screening (education verification) for {applicant_name}, with their written authorization.\n\nPlease confirm or correct the details below:\n\nStudent name: {applicant_name}\nDate of birth: {date_of_birth}\nLast four digits of SSN: {ssn_last4}\nInstitution: {institution}\nDegree: {degree}\nMajor: {major}\nAttended: {start} to {end}\nGraduation: {graduation}\n\nYou may simply reply to this email. Thank you for your assistance.\n\nBest regards,\n{staff_name}\nData At Ease – Employment Screening Services\nReference: {order_id}",
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_templates');
    }
};
