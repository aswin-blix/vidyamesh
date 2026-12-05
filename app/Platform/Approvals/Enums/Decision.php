<?php

namespace App\Platform\Approvals\Enums;

enum Decision: string
{
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Escalated = 'escalated';
    /** No step applied (below every threshold, or the workflow is off). Still recorded. */
    case AutoApproved = 'auto_approved';
    case Expired = 'expired';
}
