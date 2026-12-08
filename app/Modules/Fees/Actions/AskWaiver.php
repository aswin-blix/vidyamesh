<?php

namespace App\Modules\Fees\Actions;

use App\Modules\Fees\Enums\AdjustmentKind;
use App\Modules\Fees\Enums\DemandStatus;
use App\Modules\Fees\Enums\FeeHeadKind;
use App\Modules\Fees\Enums\WaiverStatus;
use App\Modules\Fees\FeesServiceProvider;
use App\Modules\Fees\Models\DemandWaiver;
use App\Modules\Fees\Models\FeeDemand;
use App\Platform\Approvals\Approvals;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Asks to waive or write off part or all of what is left on a due (decision 117; document 08,
 * Section 4). A waiver is for a late fee or a charge (other fees take a concession), approved by
 * the Accountant above ₹500; a write-off, of any due, always by the Principal. It reduces the
 * due only once approved, with the amount still left then.
 */
final class AskWaiver
{
    public function __construct(private readonly Approvals $approvals) {}

    /** @param  array{kind: string, amount: string, reason: string}  $input */
    public function ask(FeeDemand $demand, array $input, int $userId): DemandWaiver
    {
        $kind = AdjustmentKind::from($input['kind']);
        if ($demand->status === DemandStatus::Cancelled || ! BigDecimal::of($demand->outstanding())->isPositive()) {
            throw ValidationException::withMessages(['amount' => __('fees.waiver_nothing_left')]);
        }
        if ($kind === AdjustmentKind::Waiver && ! in_array($demand->head->kind, [FeeHeadKind::Fine, FeeHeadKind::Charge], true)) {
            throw ValidationException::withMessages(['kind' => __('fees.waiver_only_fines')]);
        }
        $amount = BigDecimal::of($input['amount'])->toScale(2);
        if ($amount->isGreaterThan($demand->outstanding())) {
            throw ValidationException::withMessages(['amount' => __('fees.waiver_more_than_left', ['amount' => $demand->outstanding()])]);
        }
        if (DemandWaiver::query()->where('fee_demand_id', $demand->id)->where('status', WaiverStatus::Waiting->value)->exists()) {
            throw ValidationException::withMessages(['amount' => __('fees.waiver_already_waiting')]);
        }

        return DB::transaction(function () use ($demand, $kind, $amount, $input, $userId) {
            $waiver = DemandWaiver::query()->create([
                'fee_demand_id' => $demand->id, 'kind' => $kind, 'amount' => (string) $amount, 'reason' => trim($input['reason']), 'requested_by' => $userId,
            ]);
            $student = $demand->student;
            $this->approvals->request(
                $kind === AdjustmentKind::Waiver ? FeesServiceProvider::WAIVER_WORKFLOW : FeesServiceProvider::WRITE_OFF_WORKFLOW,
                $waiver,
                __("fees.waiver_titles.{$kind->value}", ['due' => "{$demand->head->name} {$demand->label}", 'student' => $student->full_name]),
                ['student' => $student->full_name, 'admission_no' => $student->admission_no, 'head' => $demand->head->name, 'due' => $demand->label,
                    'outstanding' => "₹{$demand->outstanding()}", 'reason' => $waiver->reason],
                (string) $amount,
            );

            return $waiver->refresh();
        });
    }

    /** Done when the request is approved: at once, or by the approver. */
    public function decide(DemandWaiver $waiver, bool $approved): void
    {
        if ($waiver->status === WaiverStatus::Waiting) {
            $waiver->forceFill(['status' => $approved ? WaiverStatus::Approved : WaiverStatus::Rejected, 'decided_at' => now()])->save();
        }
    }

    public function withdrawn(DemandWaiver $waiver): void
    {
        if ($waiver->status === WaiverStatus::Waiting) {
            $waiver->forceFill(['status' => WaiverStatus::Withdrawn, 'decided_at' => now()])->save();
        }
    }
}
