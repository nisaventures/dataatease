<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Team Chat reactions (round 25): one row per person, message and reaction. Attachments are documents owned by the message. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_user_id')->constrained('staff_users')->cascadeOnDelete();
            $table->string('reaction', 20);
            $table->timestamp('created_at')->nullable();
            $table->unique(['chat_message_id', 'staff_user_id', 'reaction']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_reactions');
    }
};
