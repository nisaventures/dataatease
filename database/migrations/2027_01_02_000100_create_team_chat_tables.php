<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Team Chat (round 22): private conversations between Data At Ease staff, one to one
 * or in groups. Only the people in a conversation can read it. A message can mention
 * cases (@DAE-A-3); those links are kept in chat_message_orders.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_conversations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('type', 10); // direct | group
            $table->string('name', 80)->nullable(); // groups only
            $table->foreignId('created_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('chat_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_user_id')->constrained('staff_users')->cascadeOnDelete();
            $table->unsignedBigInteger('last_read_message_id')->nullable();
            $table->timestamp('left_at')->nullable();
            $table->timestamps();
            $table->unique(['chat_conversation_id', 'staff_user_id']);
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_user_id')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['chat_conversation_id', 'id']);
        });

        Schema::create('chat_message_orders', function (Blueprint $table) {
            $table->foreignId('chat_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->primary(['chat_message_id', 'order_id']);
        });

        // Every staff role may use Team Chat; it can be switched off per role or per person.
        $now = now();
        if (DB::table('permissions')->where('name', 'chat.use')->where('guard_name', 'staff')->doesntExist()) {
            DB::table('permissions')->insert(['name' => 'chat.use', 'guard_name' => 'staff', 'created_at' => $now, 'updated_at' => $now]);
        }
        $id = DB::table('permissions')->where('name', 'chat.use')->where('guard_name', 'staff')->value('id');
        foreach (DB::table('roles')->where('guard_name', 'staff')->pluck('id') as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $id, 'role_id' => $roleId]);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_message_orders');
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_participants');
        Schema::dropIfExists('chat_conversations');
        $id = DB::table('permissions')->where('name', 'chat.use')->where('guard_name', 'staff')->value('id');
        DB::table('role_has_permissions')->where('permission_id', $id)->delete();
        DB::table('model_has_permissions')->where('permission_id', $id)->delete();
        DB::table('permissions')->where('id', $id)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
