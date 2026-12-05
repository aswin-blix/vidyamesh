<?php

namespace App\Platform\Console\SignUps\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the contact person of a sign-up, with its private link (decision 74). */
class SignUpChangesMail extends Mailable
{
    public function __construct(public string $name, public string $organization, public string $url, public string $note = '') {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('signups.mail.changes_subject', ['organization' => $this->organization]));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.signups.changes');
    }
}
