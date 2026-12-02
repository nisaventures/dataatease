<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Services\Notifier;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Console\Command;

/** One reminder per invoice when it passes its due date with a balance (BL-06). */
class SendInvoiceReminders extends Command
{
    protected $signature = 'dae:invoice-reminders';

    protected $description = 'Email clients about overdue invoices (once per invoice)';

    public function handle(Notifier $notifier): int
    {
        $sent = 0;
        Invoice::with('company')->where('type', 'invoice')->whereIn('status', ['issued', 'partially_paid'])
            ->whereDate('due_date', '<', today())->whereNull('overdue_notified_at')->get()
            ->filter(fn (Invoice $i) => Money::cents($i->balance()) > 0)
            ->each(function (Invoice $invoice) use ($notifier, &$sent) {
                if ($notifier->invoiceOverdue($invoice)) {
                    $invoice->forceFill(['overdue_notified_at' => now()])->saveQuietly();
                    Audit::event('invoice_overdue_reminder', $invoice);
                    $sent++;
                }
            });
        $this->info("{$sent} overdue reminder(s) sent.");

        return self::SUCCESS;
    }
}
