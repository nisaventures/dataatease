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
        $applicant = $this->order->applicant;
        $name = $applicant->first_name.' '.$applicant->last_name;

        return (new MailMessage)
            ->subject("{$company}: {$name} – Please complete your Employment Screening form")
            ->greeting('Hello '.$applicant->first_name.',')
            ->line("{$company} has asked Data At Ease to conduct an Employment Screening as part of your application. Please complete the secure form below.")
            ->action('Open my secure form', route('apply.open', ['token' => $this->token]))
            ->line('The form takes about 5 minutes to complete.')
            ->line("This secure link was created for {$name} and is valid until {$this->expiresAt->appDate()}. If you are not {$name}, please disregard this email and do not use the link.")
            ->line('Please do not forward this email or share the link with anyone.')
            ->line('Order ID: '.$this->order->reference)
            ->salutation("Thank you,\nData At Ease");
    }
}
