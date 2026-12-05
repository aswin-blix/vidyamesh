<?php

namespace App\Platform\Approvals\Contracts;

/**
 * A record waiting for approval may say which of its values matter. If any of them
 * changes before the decision, the request is out of date. Without this, every column
 * except the timestamps counts.
 */
interface ApprovalSubject
{
    /** @return array<string, mixed> */
    public function approvalFingerprint(): array;
}
