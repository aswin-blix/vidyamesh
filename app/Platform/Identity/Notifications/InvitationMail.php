<?php

namespace App\Platform\Identity\Notifications;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sent when a school gives a member of its staff a sign-in (decision 103). */
class InvitationMail extends Mailable
{
    public function __construct(public string $name, public string $school, public string $url, public ?int $hours) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('auth.mail.invitation_subject', ['school' => $this->school]));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.identity.invitation');
    }
}
