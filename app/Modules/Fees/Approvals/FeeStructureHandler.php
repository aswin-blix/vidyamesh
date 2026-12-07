<?php

namespace App\Modules\Fees\Approvals;

use App\Modules\Fees\Actions\ApproveFeeStructure;
use App\Modules\Fees\Models\FeeStructure;
use App\Platform\Approvals\Contracts\ApprovalHandler;
use App\Platform\Approvals\Models\ApprovalRequest;
use App\Platform\Tenancy\Tenancy;
use LogicException;

/** Approves the fee structure once the Principal approves (decision 112); a rejected one stays a draft. */
final class FeeStructureHandler implements ApprovalHandler
{
    public function __construct(private readonly ApproveFeeStructure $approve, private readonly Tenancy $tenancy) {}

    public function approved(ApprovalRequest $request): void
    {
        $structure = $request->subject;
        if (! $structure instanceof FeeStructure) {
            throw new LogicException('A fee structure approval is about a fee structure.');
        }
        $this->approve->approve($structure, (int) $this->tenancy->require()->userId);
    }

    public function rejected(ApprovalRequest $request): void {}
}
