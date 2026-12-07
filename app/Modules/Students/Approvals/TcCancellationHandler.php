<?php

namespace App\Modules\Students\Approvals;

use App\Modules\Students\Actions\TransferCertificates;
use App\Platform\Approvals\Contracts\ApprovalHandler;
use App\Platform\Approvals\Models\ApprovalRequest;

/** Cancels an issued transfer certificate once the Principal approves (decision 107). */
final class TcCancellationHandler implements ApprovalHandler
{
    public function __construct(private readonly TransferCertificates $certificates) {}

    public function approved(ApprovalRequest $request): void
    {
        $this->certificates->cancel(TransferCertificateHandler::certificate($request));
    }

    public function rejected(ApprovalRequest $request): void
    {
        $this->certificates->keepIssued(TransferCertificateHandler::certificate($request));
    }
}
