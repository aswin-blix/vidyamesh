<?php

namespace App\Platform\Approvals\Events;

use App\Platform\Approvals\Models\ApprovalRequest;

/**
 * A request reached a step and is waiting. $approvers are the people who can decide it now;
 * $unassignedRoleId is set when nobody held the step's role and it went to the Principal.
 */
final readonly class ApprovalStepStarted
{
    /** @param list<int> $approvers user IDs */
    public function __construct(
        public ApprovalRequest $request,
        public array $approvers,
        public ?int $unassignedRoleId = null,
    ) {}
}
