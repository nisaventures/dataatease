<?php

namespace App\Notifications;

use App\Models\ClientUser;
use App\Models\StaffUser;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Welcome email for a new staff or client account, with a link to choose a
 * password. Sent immediately (cPanel hosting has no queue worker).
 */
class AccountInvitation extends Notification
{
    public function __construct(
        public readonly string $token,
        public readonly ?string $invitedBy = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(StaffUser|ClientUser $notifiable): MailMessage
    {
        $isStaff = $notifiable instanceof StaffUser;
        $area = $isStaff ? 'ops' : 'portal';
        $place = $isStaff ? 'the Data At Ease Operations Console' : 'the Data At Ease Client Portal for '.$notifiable->company?->name;
        $hours = (int) (config("auth.passwords.{$notifiable->getTable()}_invites.expire") / 60);

        return (new MailMessage)
            ->subject($isStaff ? 'Your Data At Ease staff account' : 'Your Data At Ease Client Portal account')
            ->greeting('Hello '.strtok($notifiable->name, ' ').',')
            ->line(($this->invitedBy ? "{$this->invitedBy} has created an account for you on " : 'An account has been created for you on ').$place.'.')
            ->line('Your sign-in email address is '.$notifiable->email.'.')
            ->action('Choose your password', route("{$area}.password.reset", ['token' => $this->token, 'email' => $notifiable->email, 'invite' => 1]))
            ->line("This link is valid for {$hours} hours. ".($isStaff || $notifiable->requiresTwoFactor()
                ? 'After choosing a password, you will set up two-step login with an authenticator app.'
                : 'After choosing your password, you can sign in right away.'))
            ->line('If you were not expecting this email, you can safely ignore it.');
    }
}
