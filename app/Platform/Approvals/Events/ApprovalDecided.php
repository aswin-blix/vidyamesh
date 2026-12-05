<?php

namespace App\Platform\Approvals\Events;

use App\Platform\Approvals\Enums\RequestStatus;
use App\Platform\Approvals\Models\ApprovalRequest;

/** A request was approved, rejected, cancelled or closed as out of date. */
final readonly class ApprovalDecided
{
    public function __construct(
        public ApprovalRequest $request,
        public RequestStatus $status,
        public ?int $decidedBy = null,
        public ?string $comment = null,
    ) {}
}
