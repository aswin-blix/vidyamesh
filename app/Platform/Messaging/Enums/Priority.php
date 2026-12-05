<?php

namespace App\Platform\Messaging\Enums;

enum Priority: string
{
    case Normal = 'normal';
    /** Skips quiet hours and goes on the critical queue: one-time codes, payment confirmations. */
    case High = 'high';
    /** Skips quiet hours and opt-outs and goes to every channel at once ("school closed today"). */
    case Emergency = 'emergency';

    public function ignoresQuietHours(): bool
    {
        return $this !== self::Normal;
    }

    public function queue(): string
    {
        return $this === self::Normal ? 'messaging' : 'critical';
    }
}
