<?php

namespace App\Modules\Fees\Demands;

use App\Modules\Fees\Enums\DemandSource;
use App\Modules\Fees\Enums\DemandStatus;
use App\Modules\Fees\Enums\FeeHeadKind;
use App\Modules\Fees\Models\FeeDemand;
use App\Modules\Fees\Models\LateFeeRule;
use App\Modules\Fees\Support\FeeDay;
use App\Modules\Fees\Support\LateFees;
use App\Modules\SchoolSetup\Models\AcademicYear;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Assessing late fees (decision 117; document 10, Section 3.4): for each installment of the year
 * (a recurring or one-time fee, never a deposit) past its due date with something still to pay, the late fee its rule charges today becomes a
 * due on the rule's fine head, owed and due today, one per installment. Run again later, a late
 * fee that has grown replaces the one before while nothing is paid on it or taken off; one paid,
 * waived or written off is left as it is.
 */
final class LateFeeAssessment
{
    public function __construct(private readonly Demands $demands) {}

    /** @return array{raised: int, changed: int} */
    public function run(AcademicYear $year): array
    {
        $today = FeeDay::today();
        $rules = LateFeeRule::query()->active()->with('fineHead')->where('academic_year_id', $year->id)->orderBy('id')->get();
        $overdue = FeeDemand::query()->with('head')->where('academic_year_id', $year->id)->where('source', DemandSource::Structure->value)
            ->whereNotIn('status', [DemandStatus::Cancelled->value, DemandStatus::Paid->value, DemandStatus::Waived->value])
            ->where('due_on', '<', $today->toDateString())->orderBy('id')->get();
        $late = FeeDemand::query()->with('adjustments')->where('academic_year_id', $year->id)->where('source', DemandSource::LateFee->value)
            ->where('status', '<>', DemandStatus::Cancelled->value)->get()->keyBy('source_id');

        $raised = 0;
        $changed = 0;
        foreach ($overdue as $demand) {
            $amount = self::amount($rules, $demand, $today);
            if ($amount === null) {
                continue;
            }
            [$rule, $fee] = $amount;
            $before = $late->get($demand->id);
            if ($before !== null && (BigDecimal::of($before->amount)->isEqualTo($fee) || BigDecimal::of($before->paid_amount)->isPositive() || $before->liveAdjustments()->isNotEmpty())) {
                continue;
            }
            $this->demands->raiseOther([
                'student_id' => $demand->student_id, 'student_enrollment_id' => $demand->student_enrollment_id, 'academic_year_id' => $year->id,
                'head' => $rule->fineHead, 'label' => __('fees.late_fee_label', ['head' => $demand->head->name, 'label' => $demand->label]),
                'accrual_on' => $today, 'due_on' => $today, 'amount' => $fee, 'source' => DemandSource::LateFee, 'source_model' => $demand,
            ]);
            $before === null ? $raised++ : $changed++;
        }

        return ['raised' => $raised, 'changed' => $changed];
    }

    /**
     * The rule for the installment and the late fee it charges today; null when none applies,
     * nothing is left to pay, or the fee is nothing yet.
     *
     * @param  Collection<int, LateFeeRule>  $rules  the year's, not archived
     * @return array{0: LateFeeRule, 1: string}|null
     */
    public static function amount(Collection $rules, FeeDemand $demand, CarbonImmutable $today): ?array
    {
        // Late fees are on recurring and one-time fees, as a rule's heads are: never on a deposit.
        if (! BigDecimal::of($demand->outstanding())->isPositive() || $demand->status === DemandStatus::Cancelled
            || ! in_array($demand->head->kind, [FeeHeadKind::Recurring, FeeHeadKind::OneTime], true)) {
            return null;
        }
        $rule = $rules->first(fn (LateFeeRule $r) => $r->heads === [] || in_array($demand->fee_head_id, $r->heads, true));
        if ($rule === null) {
            return null;
        }
        $days = (int) CarbonImmutable::parse($demand->due_on->toDateString())->diffInDays($today, false);
        $fee = LateFees::amount($rule, max(0, $days));

        return BigDecimal::of($fee)->isPositive() ? [$rule, $fee] : null;
    }
}
