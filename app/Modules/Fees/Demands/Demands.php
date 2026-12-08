<?php

namespace App\Modules\Fees\Demands;

use App\Modules\Books\Contracts\Posting\FeeLine;
use App\Modules\Books\Contracts\Posting\FeesAccrued;
use App\Modules\Books\Contracts\Posting\FeesReduced;
use App\Modules\Books\Contracts\Postings;
use App\Modules\Fees\Enums\AdjustmentKind;
use App\Modules\Fees\Enums\ConcessionStatus;
use App\Modules\Fees\Enums\DemandSource;
use App\Modules\Fees\Enums\DemandStatus;
use App\Modules\Fees\Models\DemandAdjustment;
use App\Modules\Fees\Models\DemandWaiver;
use App\Modules\Fees\Models\FeeDemand;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\FeeStructureItem;
use App\Modules\Fees\Models\PaymentAllocation;
use App\Modules\Fees\Models\StudentConcession;
use App\Modules\Fees\Models\StudentFeeOption;
use App\Modules\Fees\Models\StudentFeePlan;
use App\Modules\Fees\Plans\EnrollmentFacts;
use App\Modules\Fees\Plans\PlanCharges;
use App\Modules\Fees\Support\BooksStart;
use App\Modules\Fees\Support\FeeDay;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\Students\Models\StudentEnrollment;
use App\Platform\Tenancy\Tenancy;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Each student's dues (decision 116; document 10, Section 3): the only writer of `fee_demands`
 * and `demand_adjustments`. Charges, late fees, waivers and write-offs (decision 117) come in
 * through it too.
 *
 * A demand is raised for every installment the student's fee plans charge (`PlanCharges`), and
 * each approved concession that reduces it is an adjustment. Run after the plans are brought in
 * step (`FeePlans`), when an optional fee or a concession changes, and every night; running it
 * again changes nothing. While nothing is paid on a demand, a change follows the plans: a demand
 * no longer charged, or charged another amount, is cancelled (and replaced); an adjustment no
 * longer right is reversed (and replaced). A demand with money on it is left as it is.
 *
 * On its accrual date (the period's first day) a demand is put in the books: `FeesAccrued` for its
 * amount, then `FeesReduced` for each adjustment, all on that day; a later adjustment, reversal
 * or cancellation is posted on the day it happens. Demands that accrue before the entity's books
 * start are in its opening balances and post nothing; nor does cash basis. A demand whose day
 * cannot be posted yet (no basis chosen, no open month) waits for the next night's run.
 */
final class Demands
{
    public function __construct(private readonly Postings $postings, private readonly Tenancy $tenancy) {}

    /**
     * Every enrollment of a year, or some, as `FeePlans` leaves them.
     *
     * @param  list<int>|null  $only
     */
    public function syncYear(AcademicYear $year, ?array $only = null): void
    {
        if ($year->isClosed()) {
            return;
        }
        $facts = EnrollmentFacts::load($year, $only);
        $raised = FeeDemand::query()->where('academic_year_id', $year->id)->where('source', DemandSource::Structure->value)
            ->where('status', '<>', DemandStatus::Cancelled->value)
            ->when($only !== null, fn ($q) => $q->whereIn('student_enrollment_id', $only))
            ->distinct()->pluck('student_enrollment_id');
        $ids = $facts->keys()->merge($raised)->map(fn ($id) => (int) $id)->unique()->values();
        if ($ids->isEmpty()) {
            return;
        }

        $plans = StudentFeePlan::query()->whereIn('student_enrollment_id', $ids)
            ->whereHas('structure', fn ($q) => $q->where('academic_year_id', $year->id))
            ->with('structure.items.head.account')->orderBy('id')->get()->groupBy('student_enrollment_id');
        $options = StudentFeeOption::query()->whereIn('student_enrollment_id', $ids)->get()->groupBy('student_enrollment_id');
        $concessions = StudentConcession::query()->whereIn('student_enrollment_id', $ids)
            ->where('status', ConcessionStatus::Approved->value)->get()->groupBy('student_enrollment_id');
        $students = StudentEnrollment::query()->whereIn('id', $ids)->pluck('student_id', 'id');

        foreach ($ids as $id) {
            $fact = $facts->get($id);
            $lines = $fact === null ? [] : PlanCharges::lines($fact, $plans->get($id, collect()), $options->get($id, collect()), $concessions->get($id, collect()));
            DB::transaction(fn () => $this->syncOne($id, (int) $students->get($id), $year, $lines));
        }
        $this->accrueDue(array_values($ids->all()));
    }

    /** One student's year, as when an optional fee or a concession of theirs changed. */
    public function syncEnrollment(int $enrollmentId): void
    {
        $yearId = StudentEnrollment::query()->whereKey($enrollmentId)->value('academic_year_id');
        $year = $yearId === null ? null : AcademicYear::query()->find((int) $yearId);
        if ($year !== null) {
            $this->syncYear($year, [$enrollmentId]);
        }
    }

    /**
     * Puts in the books every demand whose accrual date has come: of some enrollments, or all.
     *
     * @param  list<int>|null  $only
     */
    public function accrueDue(?array $only = null): int
    {
        $today = FeeDay::today();
        $due = FeeDemand::query()->whereNull('accrued_at')->where('status', '<>', DemandStatus::Cancelled->value)
            ->where('accrual_on', '<=', $today->toDateString())
            ->when($only !== null, fn ($q) => $q->whereIn('student_enrollment_id', $only))
            ->with(['legalEntity', 'student', 'head.account', 'adjustments', 'allocations.payment', 'allocations.advanceEntry'])->orderBy('accrual_on')->orderBy('id')->get();

        $starts = [];
        $done = 0;
        foreach ($due as $demand) {
            $entity = $demand->legalEntity;
            $starts[$entity->id] ??= $this->booksStart($entity);
            if ($this->accrue($demand, $starts[$entity->id])) {
                $done++;
            }
        }

        return $done;
    }

    /**
     * Raises a due that is not an installment of a structure: a charge (decision 117), a late
     * fee, later an arrear or opening balance. Once for its source while it lives: the same head
     * and amount again answers the due there is; another replaces it while nothing is paid or
     * taken off.
     *
     * @param  array{student_id: int, student_enrollment_id: int, academic_year_id: int, head: FeeHead, label: string, accrual_on: CarbonImmutable, due_on: CarbonImmutable, amount: string, source: DemandSource, source_model: Model}  $due
     */
    public function raiseOther(array $due): FeeDemand
    {
        return DB::transaction(function () use ($due) {
            $source = $due['source_model'];
            $live = FeeDemand::query()->where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())
                ->where('student_enrollment_id', $due['student_enrollment_id'])->where('status', '<>', DemandStatus::Cancelled->value)
                ->with(['adjustments', 'student', 'legalEntity', 'head.account'])->lockForUpdate()->first();
            if ($live !== null) {
                if ($live->fee_head_id === $due['head']->id && BigDecimal::of($live->amount)->isEqualTo($due['amount'])) {
                    return $live;
                }
                if (BigDecimal::of($live->paid_amount)->isPositive() || $live->liveAdjustments()->isNotEmpty()) {
                    throw ValidationException::withMessages(['amount' => __('fees.due_settled_in_part')]);
                }
                $this->cancel($live, __('fees.demand_amount_changed', ['from' => $live->amount, 'to' => $due['amount']]));
            }

            $demand = FeeDemand::query()->create([
                'student_id' => $due['student_id'], 'student_enrollment_id' => $due['student_enrollment_id'], 'academic_year_id' => $due['academic_year_id'],
                'fee_head_id' => $due['head']->id, 'legal_entity_id' => $due['head']->legal_entity_id, 'label' => mb_substr($due['label'], 0, 60),
                'accrual_on' => $due['accrual_on']->toDateString(), 'due_on' => $due['due_on']->toDateString(), 'amount' => $due['amount'],
                'source' => $due['source'], 'source_type' => $source->getMorphClass(), 'source_id' => $source->getKey(),
            ]);
            $demand = $demand->refresh()->load(['adjustments', 'student', 'legalEntity', 'head.account']);
            if ($demand->accrual_on->lte($this->today())) {
                $this->accrue($demand, $this->booksStart($demand->legalEntity));
            }

            return $demand;
        });
    }

    /** No longer owed, while nothing is paid on it: its adjustments and its entry are reversed. */
    public function cancelDue(FeeDemand $demand, string $reason): void
    {
        DB::transaction(function () use ($demand, $reason) {
            $demand = FeeDemand::query()->with(['adjustments', 'student', 'legalEntity', 'head.account'])->lockForUpdate()->findOrFail($demand->id);
            if ($demand->status === DemandStatus::Cancelled) {
                return;
            }
            if (BigDecimal::of($demand->paid_amount)->isPositive()) {
                throw ValidationException::withMessages(['demand' => __('fees.due_paid_cannot_cancel')]);
            }
            $this->cancel($demand, $reason);
        });
    }

    /**
     * Money allocated to a due (decision 118): its paid amount and status follow. `Payments` calls
     * it inside its transaction, with the due locked and its allocation written.
     */
    public function settle(FeeDemand $demand, string $amount): void
    {
        $demand->loadMissing('adjustments');
        $demand->paid_amount = (string) BigDecimal::of($demand->paid_amount)->plus($amount)->toScale(2);
        $this->restate($demand);
    }

    /** An approved waiver or write-off becomes an adjustment of its due (decision 117). */
    public function waive(DemandWaiver $waiver, int $approvalRequestId): void
    {
        DB::transaction(fn () => $this->waiveNow($waiver, $approvalRequestId));
    }

    private function waiveNow(DemandWaiver $waiver, int $approvalRequestId): void
    {
        $demand = FeeDemand::query()->with(['adjustments', 'student', 'legalEntity', 'head.account'])->lockForUpdate()->findOrFail($waiver->fee_demand_id);
        if ($demand->status === DemandStatus::Cancelled || BigDecimal::of($waiver->amount)->isGreaterThan($demand->outstanding())) {
            throw ValidationException::withMessages(['amount' => __('fees.waiver_more_than_left', ['amount' => $demand->outstanding()])]);
        }
        $adjustment = DemandAdjustment::query()->create([
            'fee_demand_id' => $demand->id, 'kind' => $waiver->kind, 'amount' => (string) $waiver->amount,
            'reason' => mb_substr($waiver->reason, 0, 300), 'approval_request_id' => $approvalRequestId, 'created_by' => $waiver->requested_by,
        ]);
        $demand->adjustments->push($adjustment);
        if ($demand->accrual_entry_id !== null) {
            $this->postings->record($this->reducedEvent($demand, $adjustment, $this->today()));
        }
        $this->restate($demand);
    }

    /**
     * @param  list<array{item: FeeStructureItem, amount: string, concessions: array<int, string>}>  $lines
     */
    private function syncOne(int $enrollmentId, int $studentId, AcademicYear $year, array $lines): void
    {
        $wanted = [];
        foreach ($lines as $line) {
            if (BigDecimal::of($line['amount'])->isPositive()) {
                $wanted[$line['item']->id] = $line;
            }
        }

        $live = FeeDemand::query()->where('student_enrollment_id', $enrollmentId)->where('source', DemandSource::Structure->value)
            ->where('status', '<>', DemandStatus::Cancelled->value)->with(['adjustments', 'student', 'legalEntity'])->lockForUpdate()->get()->keyBy('source_id');

        foreach ($live as $itemId => $demand) {
            $want = $wanted[$itemId] ?? null;
            if (BigDecimal::of($demand->paid_amount)->isPositive()) {
                continue;
            }
            if ($want === null) {
                $this->cancel($demand, __('fees.demand_not_charged'));
                $live->forget($itemId);
            } elseif (! BigDecimal::of($want['amount'])->isEqualTo($demand->amount)) {
                $this->cancel($demand, __('fees.demand_amount_changed', ['from' => $demand->amount, 'to' => $want['amount']]));
                $live->forget($itemId);
            }
        }

        foreach ($wanted as $itemId => $line) {
            $demand = $live->get($itemId) ?? $this->raise($enrollmentId, $studentId, $year, $line['item'], $line['amount']);
            if (BigDecimal::of($demand->paid_amount)->isZero()) {
                $this->applyConcessions($demand, $line['concessions']);
            }
        }
    }

    private function raise(int $enrollmentId, int $studentId, AcademicYear $year, FeeStructureItem $item, string $amount): FeeDemand
    {
        $demand = FeeDemand::query()->create([
            'student_id' => $studentId, 'student_enrollment_id' => $enrollmentId, 'academic_year_id' => $year->id,
            'fee_head_id' => $item->fee_head_id, 'legal_entity_id' => $item->head->legal_entity_id, 'label' => mb_substr($item->label, 0, 60),
            'period_start' => $item->period_start->toDateString(), 'period_end' => $item->period_end->toDateString(),
            'accrual_on' => $item->period_start->toDateString(), 'due_on' => $item->due_on->toDateString(), 'amount' => $amount,
            'source' => DemandSource::Structure, 'source_type' => $item->getMorphClass(), 'source_id' => $item->id,
        ]);

        return $demand->refresh()->load(['adjustments', 'student', 'legalEntity']);
    }

    /**
     * Makes the demand's concession adjustments what the approved concessions take off it.
     *
     * @param  array<int, string>  $wanted  by concession ID
     */
    private function applyConcessions(FeeDemand $demand, array $wanted): void
    {
        // Never more than what payments, waivers and write-offs leave: a concession grown later
        // cannot take the due below nothing.
        $room = BigDecimal::of($demand->amount)->minus($demand->paid_amount)->minus($demand->liveAdjustments()
            ->where('kind', '!=', AdjustmentKind::Concession)->reduce(fn (BigDecimal $sum, DemandAdjustment $a) => $sum->plus($a->amount), BigDecimal::zero()));
        foreach ($wanted as $concessionId => $amount) {
            $take = BigDecimal::max(BigDecimal::zero(), BigDecimal::min(BigDecimal::of($amount), $room));
            $room = $room->minus($take);
            if ($take->isZero()) {
                unset($wanted[$concessionId]);
            } else {
                $wanted[$concessionId] = (string) $take->toScale(2);
            }
        }
        $live = $demand->liveAdjustments()->where('kind', AdjustmentKind::Concession)->keyBy('student_concession_id');
        $changed = false;

        foreach ($live as $concessionId => $adjustment) {
            if (! isset($wanted[$concessionId]) || ! BigDecimal::of($wanted[$concessionId])->isEqualTo($adjustment->amount)) {
                $this->reverseAdjustment($demand, $adjustment, isset($wanted[$concessionId]) ? __('fees.adjustment_changed') : __('fees.adjustment_not_applying'));
                $live->forget($concessionId);
                $changed = true;
            }
        }
        foreach ($wanted as $concessionId => $amount) {
            if (! $live->has($concessionId)) {
                $this->adjust($demand, AdjustmentKind::Concession, $amount, __('fees.adjustment_concession'), $concessionId);
                $changed = true;
            }
        }
        if ($changed) {
            $this->restate($demand);
        }
    }

    /** No longer charged: its adjustments and what it put in the books are reversed. */
    private function cancel(FeeDemand $demand, string $reason): void
    {
        foreach ($demand->liveAdjustments() as $adjustment) {
            $this->reverseAdjustment($demand, $adjustment, $reason);
        }
        if ($demand->accrual_entry_id !== null) {
            $this->postings->reverse($this->accruedEvent($demand), $this->today(), __('fees.demand_cancelled_narration', $this->words($demand)));
        }
        $demand->forceFill([
            'adjusted_amount' => '0.00', 'status' => DemandStatus::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => mb_substr($reason, 0, 300),
        ])->save();
    }

    private function adjust(FeeDemand $demand, AdjustmentKind $kind, string $amount, string $reason, ?int $concessionId = null): DemandAdjustment
    {
        $adjustment = DemandAdjustment::query()->create([
            'fee_demand_id' => $demand->id, 'kind' => $kind, 'amount' => $amount, 'student_concession_id' => $concessionId,
            'reason' => mb_substr($reason, 0, 300), 'created_by' => $this->tenancy->require()->userId,
        ]);
        $demand->adjustments->push($adjustment);
        if ($demand->accrual_entry_id !== null) {
            $this->postings->record($this->reducedEvent($demand, $adjustment, $this->today()));
        }

        return $adjustment;
    }

    private function reverseAdjustment(FeeDemand $demand, DemandAdjustment $adjustment, string $reason): void
    {
        $reversal = DemandAdjustment::query()->create([
            'fee_demand_id' => $demand->id, 'kind' => AdjustmentKind::Reversal, 'amount' => $adjustment->amount, 'reverses_id' => $adjustment->id,
            'reason' => mb_substr($reason, 0, 300), 'created_by' => $this->tenancy->require()->userId,
        ]);
        $demand->adjustments->push($reversal);
        if ($demand->accrual_entry_id !== null) {
            $this->postings->reverse($this->reducedEvent($demand, $adjustment, $this->today()), $this->today(),
                __('fees.adjustment_reversed_narration', [...$this->words($demand), 'what' => __("fees.adjustment_narrations.{$adjustment->kind->value}", $this->words($demand))]));
        }
    }

    /** Its adjusted amount and status from its adjustments and payments. */
    private function restate(FeeDemand $demand): void
    {
        $adjusted = $demand->liveAdjustments()->reduce(fn (BigDecimal $sum, DemandAdjustment $a) => $sum->plus($a->amount), BigDecimal::zero());
        $paid = BigDecimal::of($demand->paid_amount);
        $left = BigDecimal::of($demand->amount)->minus($adjusted)->minus($paid);
        $status = match (true) {
            $left->isZero() && $paid->isPositive() => DemandStatus::Paid,
            $left->isZero() => DemandStatus::Waived,
            $paid->isPositive() => DemandStatus::PartPaid,
            default => DemandStatus::Open,
        };
        $demand->forceFill(['adjusted_amount' => (string) $adjusted->toScale(2), 'status' => $status])->save();
    }

    /** Puts one demand in the books on its accrual date; false when it must wait. */
    private function accrue(FeeDemand $demand, ?CarbonImmutable $booksStart): bool
    {
        $entity = $demand->legalEntity;
        if ($entity->accounting_basis === null || $booksStart === null) {
            return false;
        }
        if ($demand->accrual_on->lt($booksStart)) {
            $demand->forceFill(['accrued_at' => now()])->save();

            return true;
        }

        try {
            DB::transaction(function () use ($demand) {
                $entry = $this->postings->record($this->accruedEvent($demand));
                if ($entry !== null) {
                    foreach ($demand->liveAdjustments() as $adjustment) {
                        $this->postings->record($this->reducedEvent($demand, $adjustment, $this->accrualDate($demand)));
                    }
                }
                $demand->forceFill(['accrued_at' => now(), 'accrual_entry_id' => $entry?->id])->save();
            });
        } catch (ValidationException $e) {
            Log::warning('A fee demand could not be put in the books yet.', ['demand' => $demand->ulid, 'errors' => $e->errors()]);

            return false;
        }

        return true;
    }

    private function booksStart(LegalEntity $entity): ?CarbonImmutable
    {
        return BooksStart::of($entity);
    }

    /** Its accrual date, or the day it was raised when that is later (a student who joined late, a changed amount). */
    private function accrualDate(FeeDemand $demand): CarbonImmutable
    {
        return $demand->accrual_on->max(CarbonImmutable::parse($demand->created_at->setTimezone('Asia/Kolkata')->toDateString()));
    }

    private function accruedEvent(FeeDemand $demand): FeesAccrued
    {
        // What was paid on it before it accrued and put in the books then is held as Fees Received in Advance (decision 118).
        $prepaid = $demand->allocations->filter(fn (PaymentAllocation $a) => $a->before_accrual && $a->inBooks())
            ->reduce(fn (BigDecimal $sum, PaymentAllocation $a) => $sum->plus($a->amount), BigDecimal::zero());

        return new FeesAccrued($demand->legalEntity, $this->accrualDate($demand), $demand, __('fees.demand_narration', $this->words($demand)), $demand->student,
            [new FeeLine($demand->head->account, (string) $demand->amount, (string) $prepaid->toScale(2))]);
    }

    private function reducedEvent(FeeDemand $demand, DemandAdjustment $adjustment, CarbonImmutable $date): FeesReduced
    {
        return new FeesReduced($demand->legalEntity, $date, $adjustment, __("fees.adjustment_narrations.{$adjustment->kind->value}", $this->words($demand)), $demand->student,
            $adjustment->kind->reduction(), (string) $adjustment->amount);
    }

    /** @return array{student: string, admission_no: string, head: string, label: string} */
    private function words(FeeDemand $demand): array
    {
        $demand->loadMissing(['student', 'head']);

        return ['student' => $demand->student->full_name, 'admission_no' => (string) $demand->student->admission_no, 'head' => $demand->head->name, 'label' => $demand->label];
    }

    private function today(): CarbonImmutable
    {
        return FeeDay::today();
    }
}
