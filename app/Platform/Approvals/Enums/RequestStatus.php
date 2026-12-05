<?php

namespace App\Platform\Approvals\Enums;

enum RequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    /** The record changed after the request was made; it must be raised again. */
    case Expired = 'expired';
}
