<?php

namespace App\Modules\Fees\Payments;

use App\Modules\Books\Contracts\Posting\AdvanceApplied;
use App\Modules\Books\Contracts\Posting\Allocation as BooksAllocation;
use App\Modules\Books\Contracts\Postings;
use App\Modules\Fees\Demands\Demands;
use App\Modules\Fees\Enums\AdvanceEntryKind;
use App\Modules\Fees\Enums\DemandStatus;
use App\Modules\Fees\Models\FeeDemand;
use App\Modules\Fees\Models\FeeSettings;
use App\Modules\Fees\Models\PaymentAllocation;
use App\Modules\Fees\Models\StudentAdvanceEntry;
use App\Modules\Fees\Support\BooksStart;
use App\Modules\Fees\Support\FeeDay;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\Students\Models\Student;
use App\Platform\Tenancy\Tenancy;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Each student's advance balance with a legal entity (decision 118; document 10, Section 3.5):
 * what payments left over, applied to their dues as they fall due, in the school's allocation
 * order. The only writer of `student_advance_entries`, with `Payments`.
 */
final class Advances
{
    public function __construct(private readonly Demands $demands, private readonly Postings $postings, private readonly Tenancy $tenancy) {}

    /** The balance now. */
    public static function balance(int $studentId, int $legalEntityId): string
    {
        $last = StudentAdvanceEntry::query()->where('student_id', $studentId)->where('legal_entity_id', $legalEntityId)->orderByDesc('id')->first();

        return $last === null ? '0.00' : (string) $last->balance_after;
    }

    /**
     * Every night: each balance applied to the dues that have fallen due, of some students or all.
     *
     * @param  list<int>|null  $only  student IDs
     */
    public function applyDue(?array $only = null): int
    {
        $pairs = StudentAdvanceEntry::query()->select(['student_id', 'legal_entity_id'])->distinct()
            ->when($only !== null, fn ($q) => $q->whereIn('student_id', $only))->get();
        $applied = 0;
        foreach ($pairs as $pair) {
            if (! BigDecimal::of(self::balance($pair->student_id, $pair->legal_entity_id))->isPositive()) {
                continue;
            }
            $applied += DB::transaction(function () use ($pair) {
                $student = Student::query()->lockForUpdate()->findOrFail($pair->student_id);

                return $this->applyFor($student, LegalEntity::query()->findOrFail($pair->legal_entity_id)) === null ? 0 : 1;
            });
        }

        return $applied;
    }

    /**
     * The student's balance applied to their dues with the entity that have fallen due by today.
     * Inside a transaction that holds the student's row.
     */
    public function applyFor(Student $student, LegalEntity $entity): ?StudentAdvanceEntry
    {
        $left = BigDecimal::of(self::balance($student->id, $entity->id));
        if (! $left->isPositive() || $entity->accounting_basis === null) {
            return null;
        }
        $today = FeeDay::today();
        $due = FeeDemand::query()->where('student_id', $student->id)->where('legal_entity_id', $entity->id)
            ->whereIn('status', [DemandStatus::Open->value, DemandStatus::PartPaid->value])->where('due_on', '<=', $today->toDateString())
            ->with(['head.account', 'adjustments'])->orderBy('id')->lockForUpdate()->get();
        $plan = [];
        foreach (Allocation::order($due, FeeSettings::current()->allocation_order) as $demand) {
            $take = BigDecimal::min($left, BigDecimal::of($demand->outstanding()));
            if ($take->isPositive()) {
                $plan[] = [$demand, (string) $take->toScale(2)];
                $left = $left->minus($take);
            }
        }
        if ($plan === []) {
            return null;
        }

        $start = BooksStart::of($entity);
        $inBooks = $start !== null && $today->gte($start);
        $total = array_reduce($plan, fn (BigDecimal $sum, array $p) => $sum->plus($p[1]), BigDecimal::zero());
        $entry = StudentAdvanceEntry::query()->create([
            'student_id' => $student->id, 'legal_entity_id' => $entity->id, 'kind' => AdvanceEntryKind::Debit, 'amount' => (string) $total->toScale(2),
            'balance_after' => (string) $left->toScale(2), 'in_books' => $inBooks, 'created_by' => $this->tenancy->require()->userId,
        ]);
        $lines = [];
        foreach ($plan as [$demand, $amount]) {
            PaymentAllocation::query()->create([
                'advance_entry_id' => $entry->id, 'fee_demand_id' => $demand->id, 'student_id' => $student->id, 'amount' => $amount, 'before_accrual' => $demand->accrued_at === null,
            ]);
            $lines[] = new BooksAllocation($demand->head->account, $amount, accrued: $demand->accrued_at !== null);
            $this->demands->settle($demand, $amount);
        }
        if ($inBooks) {
            $this->postings->record(new AdvanceApplied($entity, $today, $entry,
                __('fees.advance_applied_narration', ['student' => $student->full_name, 'admission_no' => (string) $student->admission_no]), $student, $lines));
        }

        return $entry;
    }
}
