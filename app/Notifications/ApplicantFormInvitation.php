<?php

namespace App\Notifications;

use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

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
            ->subject("Action Required: {$company}: Employment Screening form for {$name}")
            ->greeting('Dear '.$applicant->first_name.',')
            ->line("Data At Ease is conducting your Employment Screening on behalf of {$company} as part of your application process.")
            ->line('To begin, please complete your secure online form using the button below.')
            ->action('Open My Secure Form', route('apply.open', ['token' => $this->token]))
            ->line(new HtmlString('<strong>Important Security Information</strong><br>This secure link was created exclusively for you. To protect your personal information, please do not forward this email or share the link. If you are not the intended recipient, please do not access the link, and delete this email.'))
            ->line(new HtmlString('<strong>Need Assistance?</strong><br>If you have questions or have trouble accessing or completing the form, please contact our support team at <a href="mailto:assistance@dataatease.com">assistance@dataatease.com</a>.'))
            ->line('Thank you for your time and cooperation.')
            ->salutation("Sincerely,\nThe Data At Ease Team\nEmployment Screening Services\n\n*This is an automated message from Data At Ease regarding your Employment Screening.*");
    }
}
