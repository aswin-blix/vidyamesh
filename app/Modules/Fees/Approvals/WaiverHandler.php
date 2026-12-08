<?php

namespace App\Modules\Fees\Approvals;

use App\Modules\Fees\Actions\AskWaiver;
use App\Modules\Fees\Demands\Demands;
use App\Modules\Fees\Enums\WaiverStatus;
use App\Modules\Fees\Models\DemandWaiver;
use App\Platform\Approvals\Contracts\ApprovalHandler;
use App\Platform\Approvals\Enums\RequestStatus;
use App\Platform\Approvals\Models\ApprovalRequest;
use LogicException;

/**
 * A waiver or write-off is approved or rejected with its request (decision 117). Approved, it
 * becomes an adjustment of the due, which refuses (and so the approval fails) when less is left
 * on the due than was asked.
 */
final class WaiverHandler implements ApprovalHandler
{
    public function __construct(private readonly AskWaiver $waivers, private readonly Demands $demands) {}

    public function approved(ApprovalRequest $request): void
    {
        $waiver = $this->waiver($request);
        if ($waiver->status !== WaiverStatus::Waiting) {
            return;
        }
        $this->demands->waive($waiver, $request->id);
        $this->waivers->decide($waiver, true);
    }

    /** Rejected by an approver; or withdrawn by the one who asked, or left to expire. */
    public function rejected(ApprovalRequest $request): void
    {
        if ($request->status === RequestStatus::Rejected) {
            $this->waivers->decide($this->waiver($request), false);
        } else {
            $this->waivers->withdrawn($this->waiver($request));
        }
    }

    private function waiver(ApprovalRequest $request): DemandWaiver
    {
        $subject = $request->subject;
        if (! $subject instanceof DemandWaiver) {
            throw new LogicException('A waiver approval is about a waiver or write-off of a due.');
        }

        return $subject;
    }
}
