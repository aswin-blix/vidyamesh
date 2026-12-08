<?php

namespace App\Modules\Fees\Approvals;

use App\Modules\Fees\Counter\Cancellations;
use App\Modules\Fees\Models\ReceiptCancellation;
use App\Platform\Approvals\Contracts\ApprovalHandler;
use App\Platform\Approvals\Enums\RequestStatus;
use App\Platform\Approvals\Models\ApprovalRequest;
use LogicException;

/**
 * A receipt's cancellation is approved or rejected with its request (decision 121). Approved, the
 * payment is taken back; that refuses (and so the approval fails) when the receipt can no longer
 * be cancelled, such as its advance having been used since.
 */
final class ReceiptCancellationHandler implements ApprovalHandler
{
    public function __construct(private readonly Cancellations $cancellations) {}

    public function approved(ApprovalRequest $request): void
    {
        $cancellation = $this->cancellation($request);
        if ($cancellation->status === ReceiptCancellation::WAITING) {
            $this->cancellations->cancel($cancellation);
        }
    }

    /** Rejected by an approver; or withdrawn by the one who asked, or left to expire. */
    public function rejected(ApprovalRequest $request): void
    {
        $this->cancellations->decide($this->cancellation($request),
            $request->status === RequestStatus::Rejected ? ReceiptCancellation::REJECTED : ReceiptCancellation::WITHDRAWN);
    }

    private function cancellation(ApprovalRequest $request): ReceiptCancellation
    {
        $subject = $request->subject;
        if (! $subject instanceof ReceiptCancellation) {
            throw new LogicException('A receipt cancellation approval is about a request to cancel a receipt.');
        }

        return $subject;
    }
}
