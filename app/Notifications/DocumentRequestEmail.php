<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The secure upload link emailed to the candidate (round 24). Text written or edited by staff. */
class DocumentRequestEmail extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $subject,
        public readonly string $body,
        public readonly string $url,
        public readonly string $validUntil,
        public readonly ?string $replyTo = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject);
        if ($this->replyTo) {
            $mail->replyTo($this->replyTo);
        }
        $paragraphs = preg_split('/\R{2,}/', trim($this->body));
        // The staff member's own "Dear …," line is the greeting (no extra "Hello,").
        if (preg_match('/^(Dear|Hello|Hi)\b[^\n]{0,80},$/u', trim($paragraphs[0] ?? ''))) {
            $mail->greeting(trim(array_shift($paragraphs)));
        } else {
            $mail->greeting('Hello,');
        }
        foreach ($paragraphs as $paragraph) {
            $mail->line(trim($paragraph));
        }

        return $mail->action('Upload Documents', $this->url)
            ->line('This secure link was created exclusively for you and is valid until '.$this->validUntil.'. To protect your personal information, please do not forward this email or share the link.')
            ->salutation("Sincerely,\nThe Data At Ease Team\nEmployment Screening Services");
    }
}
