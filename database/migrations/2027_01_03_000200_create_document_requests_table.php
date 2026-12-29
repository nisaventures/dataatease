<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Round 24: staff email the candidate a secure link to upload documents (photos or PDFs)
 * with an optional note. Only a hash of the link's token is stored. The files are kept as
 * order documents (category "requested_document", Data At Ease only).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->string('sent_to');
            $table->foreignId('requested_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedInteger('files_count')->default(0);
            $table->text('notes')->nullable(); // encrypted JSON: [{at, text}] from the candidate
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_requests');
    }
};
