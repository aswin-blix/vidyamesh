<?php

namespace App\Platform\Messaging\Enums;

enum Channel: string
{
    case InApp = 'in_app';
    case Push = 'push';
    case Email = 'email';
    case WhatsApp = 'whatsapp';
    case Sms = 'sms';
    case Voice = 'voice';

    /** Charged to the school's credit wallet. */
    public function isPaid(): bool
    {
        return in_array($this, [self::WhatsApp, self::Sms, self::Voice], true);
    }

    /** Sent to everyone who can receive it, before the ordered channels. */
    public function isAlwaysSent(): bool
    {
        return $this === self::InApp || $this === self::Push;
    }
}
