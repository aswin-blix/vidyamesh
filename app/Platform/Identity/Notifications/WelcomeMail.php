<?php

namespace App\Platform\Identity\Notifications;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sent when a new workspace is ready for its first administrator (decision 74). */
class WelcomeMail extends Mailable
{
    public function __construct(public string $name, public string $workspace, public string $url, public ?int $hours) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('auth.mail.welcome_subject'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.identity.welcome');
    }
}
