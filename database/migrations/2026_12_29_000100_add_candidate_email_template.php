<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** A first template for the new Email Candidate tab (it can be changed or deleted under Email Templates). */
return new class extends Migration
{
    public const NAME = 'Request for Additional Information';

    public function up(): void
    {
        if (DB::table('verification_templates')->where('name', self::NAME)->exists()) {
            return;
        }
        DB::table('verification_templates')->insert([
            'name' => self::NAME, 'section' => 'candidate', 'sort' => 1, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            'subject' => 'Your Employment Screening for {client} – Information Needed ({order_id})',
            'body' => "Hello {first_name},\n\nData At Ease is completing your Employment Screening for {client}. To finish it, we need the following from you:\n\n[Describe the information or document needed.]\n\nPlease reply to this email at your earliest convenience. Thank you for your help.\n\nBest regards,\n{staff_name}\nData At Ease – Employment Screening Services\nReference: {order_id}",
        ]);
    }

    public function down(): void
    {
        DB::table('verification_templates')->where('name', self::NAME)->where('section', 'candidate')->delete();
    }
};
