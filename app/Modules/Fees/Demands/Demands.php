<?php

namespace App\Modules\Fees\Demands;

use App\Modules\Books\Contracts\Posting\FeeLine;
use App\Modules\Books\Contracts\Posting\FeesAccrued;
use App\Modules\Books\Contracts\Posting\FeesReduced;
use App\Modules\Books\Contracts\Postings;
use App\Modules\Books\Models\FiscalYear;
use App\Modules\Fees\Enums\AdjustmentKind;
use App\Modules\Fees\Enums\ConcessionStatus;
use App\Modules\Fees\Enums\DemandSource;
use App\Modules\Fees\Enums\DemandStatus;
use App\Modules\Fees\Models\DemandAdjustment;
use App\Modules\Fees\Models\FeeDemand;
use App\Modules\Fees\Models\FeeStructureItem;
use App\Modules\Fees\Models\StudentConcession;
use App\Modules\Fees\Models\StudentFeeOption;
use App\Modules\Fees\Models\StudentFeePlan;
use App\Modules\Fees\Plans\EnrollmentFacts;
use App\Modules\Fees\Plans\PlanCharges;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\Students\Models\StudentEnrollment;
use App\Platform\Tenancy\Tenancy;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Each student's dues (decision 116; document 10, Section 3): the only writer of `fee_demands`
 * and `demand_adjustments`.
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
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $due = FeeDemand::query()->whereNull('accrued_at')->where('status', '<>', DemandStatus::Cancelled->value)
            ->where('accrual_on', '<=', $today->toDateString())
            ->when($only !== null, fn ($q) => $q->whereIn('student_enrollment_id', $only))
            ->with(['legalEntity', 'student', 'head.account', 'adjustments'])->orderBy('accrual_on')->orderBy('id')->get();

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
                __('fees.adjustment_reversed_narration', $this->words($demand)));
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

    /** The first day of the entity's books: as set, or its first fiscal year's; null before it has any. */
    private function booksStart(LegalEntity $entity): ?CarbonImmutable
    {
        if ($entity->books_start_on !== null) {
            return $entity->books_start_on;
        }
        $first = FiscalYear::query()->where('legal_entity_id', $entity->id)->orderBy('starts_on')->first();

        return $first?->starts_on;
    }

    /** Its accrual date, or the day it was raised when that is later (a student who joined late, a changed amount). */
    private function accrualDate(FeeDemand $demand): CarbonImmutable
    {
        return $demand->accrual_on->max(CarbonImmutable::parse($demand->created_at->setTimezone('Asia/Kolkata')->toDateString()));
    }

    private function accruedEvent(FeeDemand $demand): FeesAccrued
    {
        return new FeesAccrued($demand->legalEntity, $this->accrualDate($demand), $demand, __('fees.demand_narration', $this->words($demand)), $demand->student,
            [new FeeLine($demand->head->account, (string) $demand->amount, (string) $demand->paid_amount)]);
    }

    private function reducedEvent(FeeDemand $demand, DemandAdjustment $adjustment, CarbonImmutable $date): FeesReduced
    {
        return new FeesReduced($demand->legalEntity, $date, $adjustment, __('fees.adjustment_narration', $this->words($demand)), $demand->student,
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
        return CarbonImmutable::now('Asia/Kolkata')->startOfDay();
    }
}
