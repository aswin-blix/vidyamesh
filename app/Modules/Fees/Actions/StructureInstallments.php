<?php

namespace App\Modules\Fees\Actions;

use App\Modules\Fees\Enums\FeeHeadKind;
use App\Modules\Fees\Enums\InstallmentSchedule;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\FeeStructure;
use App\Modules\Fees\Models\FeeStructureItem;
use App\Modules\Fees\Structures\Schedule;
use App\Modules\Fees\Structures\StructureGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A draft structure's installments (decision 112). A fee head is added with its amount for the
 * year and how it is split; each installment can then be changed. A recurring head may have
 * several installments that do not overlap; a one-time head or a deposit has one. Fines and
 * charges are raised by rules and other modules, never by a structure.
 */
final class StructureInstallments
{
    public function addHead(FeeStructure $structure, string $headUlid, string $amount, InstallmentSchedule $schedule, int $dueDay): void
    {
        StructureGuard::editable($structure);
        $head = FeeHead::query()->active()->where('ulid', $headUlid)->first()
            ?? throw ValidationException::withMessages(['head' => __('fees.head_unknown')]);
        if (! in_array($head->kind, [FeeHeadKind::Recurring, FeeHeadKind::OneTime, FeeHeadKind::Deposit], true)) {
            throw ValidationException::withMessages(['head' => __('fees.head_not_in_structures', ['name' => $head->name])]);
        }
        if ($head->kind !== FeeHeadKind::Recurring && $schedule !== InstallmentSchedule::Annual) {
            throw ValidationException::withMessages(['schedule' => __('fees.once_only', ['name' => $head->name])]);
        }
        if ($structure->items()->where('fee_head_id', $head->id)->exists()) {
            throw ValidationException::withMessages(['head' => __('fees.head_already_in', ['name' => $head->name])]);
        }

        $rows = Schedule::installments($structure->academicYear, $schedule, $amount, $dueDay);
        if ($head->kind !== FeeHeadKind::Recurring) {
            $rows[0]['label'] = mb_substr(__('fees.labels.once'), 0, 40);
        }
        DB::transaction(fn () => collect($rows)->each(fn (array $row) => $structure->items()->create([...$row, 'fee_head_id' => $head->id])));
    }

    /** @param  array{label: string, period_start: string, period_end: string, due_on: string, amount: string}  $input */
    public function change(FeeStructureItem $item, array $input): void
    {
        $structure = $item->structure;
        StructureGuard::editable($structure);
        $year = $structure->academicYear;

        if ($input['period_start'] < $year->starts_on->toDateString() || $input['period_end'] > $year->ends_on->toDateString()) {
            throw ValidationException::withMessages(['period_start' => __('fees.period_outside_year', ['year' => $year->name])]);
        }
        if ($input['due_on'] < $year->starts_on->subMonthsNoOverflow(3)->toDateString()) {
            throw ValidationException::withMessages(['due_on' => __('fees.due_too_early', ['year' => $year->name])]);
        }
        $overlap = $structure->items()->where('fee_head_id', $item->fee_head_id)->where('id', '<>', $item->id)
            ->where('period_start', '<=', $input['period_end'])->where('period_end', '>=', $input['period_start'])->value('label');
        if ($overlap !== null) {
            throw ValidationException::withMessages(['period_start' => __('fees.period_overlaps', ['label' => $overlap])]);
        }

        $item->fill(['label' => trim($input['label']), 'period_start' => $input['period_start'], 'period_end' => $input['period_end'], 'due_on' => $input['due_on'], 'amount' => $input['amount']])->save();
    }

    /** Takes one installment out; the head's last one cannot go this way (remove the head instead). */
    public function remove(FeeStructureItem $item): void
    {
        StructureGuard::editable($item->structure);
        if (! $item->structure->items()->where('fee_head_id', $item->fee_head_id)->where('id', '<>', $item->id)->exists()) {
            throw ValidationException::withMessages(['item' => __('fees.last_installment')]);
        }
        $item->delete();
    }

    public function removeHead(FeeStructure $structure, FeeHead $head): void
    {
        StructureGuard::editable($structure);
        DB::transaction(fn () => $structure->items()->where('fee_head_id', $head->id)->get()->each->delete());
    }
}
