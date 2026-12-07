<?php

namespace App\Modules\Students\Approvals;

use App\Modules\Students\Actions\TransferCertificates;
use App\Modules\Students\Models\TransferCertificate;
use App\Platform\Approvals\Contracts\ApprovalHandler;
use App\Platform\Approvals\Models\ApprovalRequest;
use LogicException;

/** Issues a transfer certificate once the Principal approves it (decision 107). */
final class TransferCertificateHandler implements ApprovalHandler
{
    public function __construct(private readonly TransferCertificates $certificates) {}

    public function approved(ApprovalRequest $request): void
    {
        $this->certificates->issue(self::certificate($request), $request);
    }

    public function rejected(ApprovalRequest $request): void
    {
        $this->certificates->refuse(self::certificate($request));
    }

    public static function certificate(ApprovalRequest $request): TransferCertificate
    {
        $subject = $request->subject;
        if (! $subject instanceof TransferCertificate) {
            throw new LogicException('A transfer certificate request is about a transfer certificate.');
        }

        return $subject;
    }
}
