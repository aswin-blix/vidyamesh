<?php

namespace App\Modules\Fees\Approvals;

use App\Modules\Fees\Actions\GiveConcession;
use App\Modules\Fees\Models\StudentConcession;
use App\Platform\Approvals\Contracts\ApprovalHandler;
use App\Platform\Approvals\Enums\RequestStatus;
use App\Platform\Approvals\Models\ApprovalRequest;
use LogicException;

/** A concession is approved or rejected with its request (decision 114). */
final class ConcessionHandler implements ApprovalHandler
{
    public function __construct(private readonly GiveConcession $concessions) {}

    public function approved(ApprovalRequest $request): void
    {
        $this->concessions->decide($this->concession($request), true);
    }

    /** Rejected by an approver; or withdrawn by the one who asked, or left to expire. */
    public function rejected(ApprovalRequest $request): void
    {
        if ($request->status === RequestStatus::Rejected) {
            $this->concessions->decide($this->concession($request), false);
        } else {
            $this->concessions->withdrawn($this->concession($request));
        }
    }

    private function concession(ApprovalRequest $request): StudentConcession
    {
        $subject = $request->subject;
        if (! $subject instanceof StudentConcession) {
            throw new LogicException('A concession approval is about a student\'s concession.');
        }

        return $subject;
    }
}
