<?php

namespace App\Platform\Approvals\Contracts;

use App\Platform\Approvals\Models\ApprovalRequest;

/**
 * What a module runs when its request is decided. Both methods run inside the
 * transaction that records the decision: if one throws, the decision is not recorded.
 */
interface ApprovalHandler
{
    /** The last step approved, or no step applied. */
    public function approved(ApprovalRequest $request): void;

    /** Rejected, cancelled by the requester, or out of date: see $request->status. */
    public function rejected(ApprovalRequest $request): void;
}
