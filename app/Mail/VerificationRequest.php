<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** A verification request to an employer, school, reference or licence board, written by staff. */
class VerificationRequest extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $subjectLine, public string $text, public string $replyToAddress, public string $staffName,
        public string $footer = "This request was sent by Data At Ease, a consumer reporting agency, with the applicant's written authorization. Please reply to this email.") {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine, replyTo: [new Address($this->replyToAddress, $this->staffName.' – Data At Ease')]);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.verification-request', text: 'mail.verification-request-text');
    }
}
