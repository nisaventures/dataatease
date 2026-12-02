<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\StaffUser;
use App\Services\Notifier;
use Illuminate\Console\Command;

/**
 * Morning summary for staff: cases due soon or overdue against their target.
 * Staff get the cases assigned to them (case or search); staff who manage
 * cases and chose "all cases" get the full list. Nobody gets an empty email.
 */
class SendDueDigest extends Command
{
    protected $signature = 'dae:due-digest';

    protected $description = 'Email staff the cases that are due soon or overdue';

    public function handle(Notifier $notifier): int
    {
        $open = Order::whereIn('status', ['requested', 'ongoing'])->with(['applicant', 'company', 'searches.product'])->get()
            ->filter(fn (Order $o) => in_array($o->ageTone(), ['warning', 'danger'], true))
            ->sortByDesc(fn (Order $o) => $o->businessDays())->values();

        $sent = 0;
        foreach (StaffUser::where('is_active', true)->get() as $staff) {
            $everything = $staff->can('cases.manage') && $staff->notificationSetting('due_digest', 'scope', 'mine') === 'all';
            $mine = $everything ? $open : $open->filter(fn (Order $o) => $o->assigned_to === $staff->id || $o->searches->contains('assigned_to', $staff->id))->values();
            if ($mine->isNotEmpty() && $notifier->dueDigest($staff, $mine)) {
                $sent++;
            }
        }

        $this->info("{$sent} summary email(s) sent for {$open->count()} case(s).");

        return self::SUCCESS;
    }
}
