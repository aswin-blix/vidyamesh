<?php

namespace App\Modules\Books\Approvals;

use App\Modules\Books\Actions\LockPeriods;
use App\Modules\Books\Models\FiscalPeriod;
use App\Platform\Approvals\Contracts\ApprovalHandler;
use App\Platform\Approvals\Models\ApprovalRequest;
use App\Platform\Tenancy\Tenancy;
use LogicException;

/** Locks the month once the Principal approves (decision 110); nothing happens otherwise. */
final class PeriodLockHandler implements ApprovalHandler
{
    public function __construct(private readonly LockPeriods $periods, private readonly Tenancy $tenancy) {}

    public function approved(ApprovalRequest $request): void
    {
        $period = $request->subject;
        if (! $period instanceof FiscalPeriod) {
            throw new LogicException('A period lock request is about a fiscal period.');
        }
        // Locked by the person who approved it.
        $this->periods->lock($period, (int) $this->tenancy->require()->userId);
    }

    public function rejected(ApprovalRequest $request): void {}
}
