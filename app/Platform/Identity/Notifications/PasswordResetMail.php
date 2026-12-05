<?php

namespace App\Platform\Identity\Notifications;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PasswordResetMail extends Mailable
{
    public function __construct(public string $name, public string $url, public int $minutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('auth.mail.reset_subject'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.identity.password-reset');
    }
}
