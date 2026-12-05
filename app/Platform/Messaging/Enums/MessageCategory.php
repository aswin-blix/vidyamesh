<?php

namespace App\Platform\Messaging\Enums;

/** Decides who may opt out: nobody from transactional messages, parents from promotional ones. */
enum MessageCategory: string
{
    case Transactional = 'transactional';
    case Service = 'service';
    case Promotional = 'promotional';

    /** Whether a person may switch a channel of this category off. */
    public function canOptOut(): bool
    {
        return $this !== self::Transactional;
    }
}
