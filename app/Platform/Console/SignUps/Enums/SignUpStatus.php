<?php

namespace App\Platform\Console\SignUps\Enums;

/** Where a sign-up stands (decision 74). */
enum SignUpStatus: string
{
    /** The private link has been emailed and not yet opened. */
    case EmailPending = 'email_pending';
    /** The email is proved; the applicant is filling in the rest. */
    case Draft = 'draft';
    case Submitted = 'submitted';
    case ChangesRequested = 'changes_requested';
    case Approved = 'approved';
    case Rejected = 'rejected';

    /** The applicant may still change details and documents. */
    public function isEditable(): bool
    {
        return in_array($this, [self::EmailPending, self::Draft, self::ChangesRequested], true);
    }

    /** Waiting for a decision by Vidyamesh staff. */
    public function isAwaitingReview(): bool
    {
        return $this === self::Submitted;
    }

    public function isOpen(): bool
    {
        return ! in_array($this, [self::Approved, self::Rejected], true);
    }
}
