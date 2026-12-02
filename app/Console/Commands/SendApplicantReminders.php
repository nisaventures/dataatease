<?php

namespace App\Console\Commands;

use App\Models\ApplicantInvitation;
use App\Models\SystemSetting;
use App\Services\Notifier;
use App\Support\Audit;
use Illuminate\Console\Command;

/**
 * Reminds invited applicants who have not submitted the form, on the days
 * after the invitation set in System settings (default 2, 5 and 9), using
 * the same secure link. Runs hourly from the scheduler; each reminder is sent once.
 */
class SendApplicantReminders extends Command
{
    protected $signature = 'dae:send-reminders';

    protected $description = 'Email reminders to applicants who have not completed their form';

    public function handle(Notifier $notifier): int
    {
        $days = collect(SystemSetting::get('reminder_days', config('notifications.reminder_days')))->map(fn ($d) => (int) $d)->filter()->sort()->values();
        if ($days->isEmpty()) {
            $this->info('Applicant reminders are switched off.');

            return self::SUCCESS;
        }

        $sent = 0;
        ApplicantInvitation::whereNull('revoked_at')->where('expires_at', '>', now())
            ->whereHas('order', fn ($q) => $q->where('status', 'invited'))
            ->with('order.applicant', 'order.company')->chunkById(100, function ($invitations) use ($days, $notifier, &$sent) {
                foreach ($invitations as $invitation) {
                    $due = $days->get($invitation->reminders_sent);
                    if ($due === null || $invitation->created_at->addDays($due)->isFuture() || ! $invitation->token_encrypted) {
                        continue;
                    }
                    if ($notifier->applicantReminder($invitation, $invitation->token_encrypted)) {
                        $invitation->forceFill(['reminders_sent' => $invitation->reminders_sent + 1, 'last_reminded_at' => now()])->saveQuietly();
                        Audit::event('applicant_reminded', $invitation->order, ['reminder' => $invitation->reminders_sent]);
                        $sent++;
                    }
                }
            });

        $this->info("{$sent} reminder(s) sent.");

        return self::SUCCESS;
    }
}
