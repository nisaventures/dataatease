<?php

namespace App\Notifications;

use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Email to the applicant with their secure, expiring form link. */
class ApplicantFormInvitation extends Notification
{
    public function __construct(
        public readonly Order $order,
        public readonly string $token,
        public readonly CarbonInterface $expiresAt,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $company = $this->order->company->name;

        return (new MailMessage)
            ->subject("{$company}: please complete your background check form")
            ->greeting('Hello '.$this->order->applicant->first_name.',')
            ->line("{$company} has asked Data@Ease to carry out a background check as part of your application. Please complete the secure form below.")
            ->action('Open my secure form', route('apply.open', ['token' => $this->token]))
            ->line('It takes about 10 minutes. Your answers are saved as you go, so you can stop and come back using this same link.')
            ->line('This link is personal to you and works until '.$this->expiresAt->format('F j, Y').'. Please do not forward it.')
            ->line('Order reference: '.$this->order->reference)
            ->salutation("Thank you,\nData@Ease");
    }
}
