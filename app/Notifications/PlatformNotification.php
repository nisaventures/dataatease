<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One notification, by email and/or in the in-app notification centre,
 * according to the recipient's preferences. Content is rendered from the
 * editable template and never includes sensitive personal data or document
 * links (only a link to the secure portal).
 */
class PlatformNotification extends Notification
{
    public function __construct(
        public readonly string $event,
        public readonly string $subject,
        public readonly string $body,
        public readonly string $action,
        public readonly string $url,
        // In-app first: if the email then fails (mail server down or misconfigured), the in-app
        // notification and the bell badge are already saved (round 26).
        public readonly array $channels = ['database', 'mail'],
    ) {}

    public function via(object $notifiable): array
    {
        if (! method_exists($notifiable, 'wantsNotification')) {
            return array_values(array_intersect($this->channels, ['mail'])); // applicants and shared mailboxes: email only
        }

        return array_values(array_filter($this->channels, fn ($channel) => $notifiable->wantsNotification($this->event, $channel === 'database' ? 'in_app' : 'email')));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject)->greeting('Hello'.(isset($notifiable->name) ? ' '.strtok((string) $notifiable->name, ' ') : '').',');
        foreach (preg_split("/\n{2,}/", trim($this->body)) as $paragraph) {
            $mail->line(trim($paragraph));
        }

        return $mail->action($this->action, $this->url)
            ->line('For your security, this email contains no personal details or attachments. Please sign in to view the full details.')
            ->salutation("Thank you,\nData At Ease");
    }

    public function toArray(object $notifiable): array
    {
        return ['event' => $this->event, 'title' => $this->subject, 'body' => $this->body, 'url' => $this->url];
    }
}
