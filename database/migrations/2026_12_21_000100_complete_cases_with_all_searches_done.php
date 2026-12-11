<?php

use App\Models\Order;
use Illuminate\Database\Migrations\Migration;

/**
 * Data fix: a case whose searches were all completed while it was still
 * Requested stayed Ongoing after "Move to Ongoing" (fixed in CaseProcessing).
 * Every Ongoing case whose searches are all completed is now completed, with
 * the time its last search was completed. Safe to run more than once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Order::where('status', 'ongoing')
            ->whereHas('searches')
            ->whereDoesntHave('searches', fn ($q) => $q->where('status', '!=', 'completed'))
            ->get()
            ->each(function (Order $order) {
                $order->forceFill(['completed_at' => $order->searches()->max('completed_at') ?? now()])->save();
                $order->transitionTo('completed', 'All searches completed (status corrected by database update)');
            });
    }

    public function down(): void
    {
        // Status corrections are not reversed.
    }
};
