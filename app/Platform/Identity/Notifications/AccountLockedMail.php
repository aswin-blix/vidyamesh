<?php

namespace App\Platform\Identity\Notifications;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AccountLockedMail extends Mailable
{
    public function __construct(public string $name, public int $minutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('auth.mail.locked_subject'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.identity.account-locked');
    }
}
