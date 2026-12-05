<?php

namespace App\Platform\Messaging\Enums;

enum MessageStatus: string
{
    case Queued = 'queued';
    case Held = 'held';
    case Skipped = 'skipped';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Read = 'read';
}
