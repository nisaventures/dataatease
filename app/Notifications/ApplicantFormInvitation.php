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
            ->subject("{$company}: please complete your Employment Screening form")
            ->greeting('Hello '.$this->order->applicant->first_name.',')
            ->line("{$company} has asked Data At Ease to conduct an Employment Screening as part of your application. Please complete the secure form below.")
            ->action('Open my secure form', route('apply.open', ['token' => $this->token]))
            ->line('The form takes about 10 minutes to complete. Your answers are saved as you go, so you can stop and return later using the same link.')
            ->line('This link is personal to you and is valid until '.$this->expiresAt->appDate().'. Please do not forward it.')
            ->line('Order ID: '.$this->order->reference)
            ->salutation("Thank you,\nData At Ease");
    }
}
