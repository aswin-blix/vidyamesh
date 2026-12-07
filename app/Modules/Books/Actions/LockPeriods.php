<?php

namespace App\Modules\Books\Actions;

use App\Modules\Books\BooksServiceProvider;
use App\Modules\Books\Enums\PeriodStatus;
use App\Modules\Books\Models\FiscalPeriod;
use App\Platform\Approvals\Approvals;
use App\Platform\Approvals\Models\ApprovalRequest;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Locking a month of the books (decision 110; document 08, "Period lock": the Accountant asks,
 * the Principal approves). A month is locked after it has ended, and after every earlier month of
 * the entity; once locked it is never opened again, and a late correction is dated in an open month.
 */
final class LockPeriods
{
    public function __construct(private readonly Approvals $approvals) {}

    public function ask(FiscalPeriod $period, string $reason): ApprovalRequest
    {
        $this->assertLockable($period);
        $period->loadMissing('fiscalYear.legalEntity');
        $waiting = ApprovalRequest::query()->where('subject_type', $period->getMorphClass())->where('subject_id', $period->id)->where('status', 'pending')->exists();
        if ($waiting) {
            throw ValidationException::withMessages(['period' => __('accounting.lock_waiting', ['period' => $period->name])]);
        }

        return $this->approvals->request(BooksServiceProvider::PERIOD_LOCK_WORKFLOW, $period,
            __('accounting.lock_title', ['period' => $period->name, 'entity' => $period->fiscalYear->legalEntity->name]),
            ['entity' => $period->fiscalYear->legalEntity->name, 'period' => $period->name, 'reason' => $reason]);
    }

    /** Done when the Principal approves. */
    public function lock(FiscalPeriod $period, int $userId): void
    {
        $this->assertLockable($period);
        $period->forceFill(['status' => PeriodStatus::Locked, 'locked_by' => $userId, 'locked_at' => now()])->save();
    }

    private function assertLockable(FiscalPeriod $period): void
    {
        if ($period->status === PeriodStatus::Locked) {
            throw ValidationException::withMessages(['period' => __('accounting.already_locked', ['period' => $period->name])]);
        }
        if ($period->ends_on->greaterThanOrEqualTo(CarbonImmutable::now('Asia/Kolkata')->startOfDay())) {
            throw ValidationException::withMessages(['period' => __('accounting.not_ended', ['period' => $period->name])]);
        }
        $earlier = FiscalPeriod::query()->where('legal_entity_id', $period->legal_entity_id)->where('starts_on', '<', $period->starts_on->toDateString())
            ->where('status', PeriodStatus::Open->value)->orderBy('starts_on')->first();
        if ($earlier !== null) {
            throw ValidationException::withMessages(['period' => __('accounting.earlier_open', ['earlier' => $earlier->name])]);
        }
    }
}
