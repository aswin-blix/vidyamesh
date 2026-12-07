<?php

namespace App\Modules\Students\Enums;

/** Where a transfer certificate is (decision 107). */
enum TcStatus: string
{
    /** Asked for, waiting for the Principal's approval. */
    case Pending = 'pending';
    /** Approved: numbered, printed and in the register. */
    case Issued = 'issued';
    /** Not issued: rejected, withdrawn by who asked, or out of date because the records changed. */
    case Refused = 'refused';
    /** Issued, and its cancellation waits for the Principal. */
    case CancelPending = 'cancel_pending';
    /** Cancelled: it keeps its number, and checking its code says cancelled. */
    case Cancelled = 'cancelled';
}
