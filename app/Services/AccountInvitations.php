<?php

namespace App\Services;

use App\Models\ClientUser;
use App\Models\StaffUser;
use App\Notifications\AccountInvitation;
use App\Support\Audit;
use Illuminate\Support\Facades\Password;
use Throwable;

/**
 * Sends account invitations and password reset links and reports honestly
 * whether the email actually left the system.
 */
class AccountInvitations
{
    /** Why email cannot be delivered right now, or null when sending is configured. */
    public static function deliveryProblem(): ?string
    {
        return match (config('mail.default')) {
            'log' => 'Email sending is switched off (MAIL_MAILER=log in the .env file): emails are written to storage/logs/laravel.log instead of being sent.',
            default => null,
        };
    }

    /** Whether the user has never chosen their own password (still an invitation). */
    public static function isPendingInvitation(StaffUser|ClientUser $user): bool
    {
        return $user->password_changed_at === null && $user->last_login_at === null;
    }

    /** @return array{sent: bool, message: string} */
    public function invite(StaffUser|ClientUser $user, ?StaffUser $by = null): array
    {
        $broker = Password::broker($user->getTable().'_invites');

        return $this->deliver($user, 'invitation', function () use ($user, $by, $broker) {
            $user->notify(new AccountInvitation($broker->createToken($user), $by?->name));
        });
    }

    /** Invitation again if the user never signed in, otherwise a password reset link. @return array{sent: bool, message: string} */
    public function resend(StaffUser|ClientUser $user, ?StaffUser $by = null): array
    {
        if (self::isPendingInvitation($user)) {
            return $this->invite($user, $by);
        }

        return $this->deliver($user, 'password reset link', function () use ($user) {
            $broker = Password::broker($user->getTable());
            $user->sendPasswordResetNotification($broker->createToken($user));
        });
    }

    /** @return array{sent: bool, message: string} */
    private function deliver(StaffUser|ClientUser $user, string $what, callable $send): array
    {
        try {
            $send();
        } catch (Throwable $e) {
            report($e);
            Audit::event('email_failed', $user, ['type' => $what, 'error' => mb_substr($e->getMessage(), 0, 250)]);

            return ['sent' => false, 'message' => "The {$what} to {$user->email} could not be sent: ".mb_substr($e->getMessage(), 0, 200).' Check the email settings under Administration → Email, then use “Resend”.'];
        }

        Audit::event($what === 'invitation' ? 'invitation_sent' : 'password_reset_sent', $user);

        if ($problem = self::deliveryProblem()) {
            return ['sent' => false, 'message' => "The {$what} for {$user->email} was NOT emailed. {$problem}"];
        }

        return ['sent' => true, 'message' => ucfirst($what)." sent to {$user->email}."];
    }
}
