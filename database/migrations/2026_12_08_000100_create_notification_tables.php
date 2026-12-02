<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Part 7 – Notifications: in-app notification centre, per-user preferences, editable templates, reminders. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        foreach (['client_users', 'staff_users'] as $users) {
            Schema::table($users, fn (Blueprint $table) => $table->json('notification_settings')->nullable()->after('theme'));
        }

        Schema::create('notification_templates', function (Blueprint $table) {
            $table->id();
            $table->string('event', 40);
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete(); // null = default for everyone
            $table->string('subject');
            $table->text('body');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['event', 'company_id']);
        });

        Schema::table('applicant_invitations', function (Blueprint $table) {
            $table->text('token_encrypted')->nullable()->after('token_hash'); // so reminders can resend the same link
            $table->unsignedTinyInteger('reminders_sent')->default(0)->after('revoked_at');
            $table->timestamp('last_reminded_at')->nullable()->after('reminders_sent');
        });
    }

    public function down(): void
    {
        Schema::table('applicant_invitations', fn (Blueprint $t) => $t->dropColumn(['token_encrypted', 'reminders_sent', 'last_reminded_at']));
        Schema::dropIfExists('notification_templates');
        foreach (['client_users', 'staff_users'] as $users) {
            Schema::table($users, fn (Blueprint $t) => $t->dropColumn('notification_settings'));
        }
        Schema::dropIfExists('notifications');
    }
};
