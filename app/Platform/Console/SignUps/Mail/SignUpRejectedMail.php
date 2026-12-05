<?php

namespace App\Platform\Console\SignUps\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the contact person when Vidyamesh turns a sign-up down, with the reason (decision 74). */
class SignUpRejectedMail extends Mailable
{
    public function __construct(public string $name, public string $organization, public string $reason) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('signups.mail.rejected_subject', ['organization' => $this->organization]));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.signups.rejected');
    }
}
