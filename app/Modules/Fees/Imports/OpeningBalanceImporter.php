<?php

namespace App\Modules\Fees\Imports;

use App\Modules\Fees\Demands\Demands;
use App\Modules\Fees\Enums\DemandSource;
use App\Modules\Fees\Enums\DemandStatus;
use App\Modules\Fees\Models\FeeDemand;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\FeeOpeningBalance;
use App\Modules\Fees\Support\BooksStart;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\Students\Enums\EnrollmentStatus;
use App\Modules\Students\Models\StudentEnrollment;
use App\Platform\Imports\Contracts\Importer;
use App\Platform\Imports\Enums\ColumnType;
use App\Platform\Imports\ImportColumn;
use App\Platform\Imports\ImportContext;
use App\Platform\Imports\RowCheck;
use App\Platform\Imports\Values;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Opening fee balances (decision 119; decision 104 moved them here): what each student owed when
 * the school moved to Vidyamesh, from its old registers. Each row is raised as a due of the
 * student's enrollment in the current year (`source = opening`), on the fee head it was owed
 * for, due on the day it fell due. An opening balance is what was owed before the books of the
 * head's entity start, which must be set: it is in their opening balances, never posted by Fees.
 * Payments settle it like any due, in the school's order. Taking the import back cancels the dues not paid on or reduced.
 */
final class OpeningBalanceImporter implements Importer
{
    public function __construct(private readonly Demands $demands) {}

    public function columns(): array
    {
        $c = fn (string $key) => "fees.import.columns.{$key}";

        return [
            new ImportColumn('student', $c('student'), ColumnType::Lookup, required: true, example: '0412', aliases: ['Admission No', 'Adm No', 'Admn No', 'Admission number', 'Admission no.'], maxLength: 40),
            new ImportColumn('head', $c('head'), ColumnType::Lookup, required: true, example: 'Tuition Fee', aliases: ['Fee head', 'Fee', 'Head', 'Particulars']),
            new ImportColumn('label', $c('label'), required: true, example: 'Balance of 2025-26', aliases: ['Description', 'For', 'Period', 'Term'], maxLength: 60),
            new ImportColumn('amount', $c('amount'), ColumnType::Decimal, required: true, example: '12500', aliases: ['Balance', 'Amount due', 'Due', 'Outstanding', 'Arrears'], total: true),
            new ImportColumn('due_on', $c('due_on'), ColumnType::Date, required: true, example: '10/03/2026', aliases: ['Due date', 'Date', 'Last date']),
        ];
    }

    public function customFieldEntity(): ?string
    {
        return null;
    }

    /** The student by admission number: their enrollment in the current year. A fee head by name or code. */
    public function lookup(string $column, string $text): int|string|null
    {
        $wanted = Values::comparable($text);

        return match ($column) {
            'student' => StudentEnrollment::query()->where('academic_year_id', AcademicYear::query()->where('is_current', true)->value('id'))
                ->where('status', '<>', EnrollmentStatus::Cancelled->value)
                ->whereHas('student', fn ($q) => $q->whereLike('admission_no', addcslashes(trim($text), '%_\\')))
                ->orderByDesc('id')->value('id'),
            'head' => FeeHead::query()->active()->get()
                ->first(fn (FeeHead $h) => Values::comparable($h->name) === $wanted || ($h->code !== null && Values::comparable($h->code) === $wanted))?->id,
            default => null,
        };
    }

    public function check(array $values, int $rowNo, ImportContext $context): RowCheck
    {
        $check = new RowCheck;
        if (! BigDecimal::of((string) $values['amount'])->isPositive()) {
            $check->error('amount', __('fees.charge_amount_invalid'));
        }
        $head = FeeHead::query()->with('legalEntity')->findOrFail((int) $values['head']);
        $due = CarbonImmutable::parse((string) $values['due_on']);
        $start = BooksStart::of($head->legalEntity);
        if ($start === null || $head->legalEntity->accounting_basis === null) {
            $check->error('head', __('fees.import.books_not_started', ['entity' => $head->legalEntity->name]));
        } elseif ($due->gte($start)) {
            $check->error('due_on', __('fees.import.after_books_start', ['entity' => $head->legalEntity->name, 'date' => $start->format('d/m/Y')]));
        }

        $enrollment = (int) $values['student'];
        $label = trim((string) $values['label']);
        $key = "{$enrollment}|{$head->id}|".mb_strtolower($label);
        if (($earlier = $context->seen('balance', $key, $rowNo)) !== null) {
            $check->error('label', __('fees.import.same_as_row', ['row' => $earlier]));
        } elseif (FeeOpeningBalance::query()->where('student_enrollment_id', $enrollment)->where('fee_head_id', $head->id)->whereLike('label', addcslashes($label, '%_\\'))
            ->whereHas('demand', fn ($q) => $q->where('status', '<>', DemandStatus::Cancelled->value))->exists()) {
            $check->error('label', __('fees.import.already_imported'));
        }
        // Fees the structures charge on the same head up to that day: perhaps counted twice.
        if (FeeDemand::query()->where('student_enrollment_id', $enrollment)->where('fee_head_id', $head->id)->where('source', DemandSource::Structure->value)
            ->where('status', '<>', DemandStatus::Cancelled->value)->where('due_on', '<=', $due->toDateString())->exists()) {
            $check->warn(__('fees.import.also_from_structures', ['head' => $head->name]));
        }

        return $check;
    }

    public function persist(array $values, ImportContext $context): Model
    {
        $enrollment = StudentEnrollment::query()->findOrFail((int) $values['student']);
        $head = FeeHead::query()->findOrFail((int) $values['head']);
        $due = CarbonImmutable::parse((string) $values['due_on']);

        return DB::transaction(function () use ($enrollment, $head, $due, $values, $context) {
            $balance = FeeOpeningBalance::query()->create([
                'student_enrollment_id' => $enrollment->id, 'fee_head_id' => $head->id, 'label' => trim((string) $values['label']),
                'amount' => (string) $values['amount'], 'due_on' => $due->toDateString(), 'created_by' => $context->batch->started_by,
            ]);
            $this->demands->raiseOther([
                'student_id' => $enrollment->student_id, 'student_enrollment_id' => $enrollment->id, 'academic_year_id' => $enrollment->academic_year_id,
                'head' => $head, 'label' => $balance->label, 'accrual_on' => $due, 'due_on' => $due, 'amount' => (string) $balance->amount,
                'source' => DemandSource::Opening, 'source_model' => $balance,
            ]);

            return $balance;
        });
    }

    /** Paid on, reduced, or waiting for a waiver: it can no longer be taken back. */
    public function inUse(Model $record): bool
    {
        $demand = $record instanceof FeeOpeningBalance ? $record->demand : null;

        return $demand === null || BigDecimal::of($demand->paid_amount)->isPositive() || $demand->adjustments()->exists() || $demand->waivers()->exists();
    }

    /** Cancels its due (rule 7: never deleted). */
    public function undo(Model $record): void
    {
        if ($record instanceof FeeOpeningBalance && $record->demand !== null) {
            $this->demands->cancelDue($record->demand, __('fees.import.taken_back'));
        }
    }
}
