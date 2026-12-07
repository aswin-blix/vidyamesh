<?php

namespace App\Modules\Fees\Structures;

use App\Modules\Fees\Enums\FeeStructureStatus;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\FeeStructure;
use App\Modules\Fees\Models\FeeStructureItem;
use App\Platform\Approvals\Models\ApprovalRequest;
use Illuminate\Validation\ValidationException;

/**
 * What must hold before a structure is changed, and before it is approved (decision 112).
 */
final class StructureGuard
{
    public static function waiting(FeeStructure $structure): bool
    {
        return ApprovalRequest::query()->where('subject_type', $structure->getMorphClass())->where('subject_id', $structure->id)->where('status', 'pending')->exists();
    }

    /** A draft that is not archived, not waiting for the Principal, in a year that is not closed. */
    public static function editable(FeeStructure $structure): void
    {
        if (! $structure->isDraft()) {
            throw ValidationException::withMessages(['structure' => __('fees.structure_approved', ['name' => $structure->name])]);
        }
        if ($structure->archived_at !== null) {
            throw ValidationException::withMessages(['structure' => __('fees.structure_archived', ['name' => $structure->name])]);
        }
        if (self::waiting($structure)) {
            throw ValidationException::withMessages(['structure' => __('fees.structure_waiting', ['name' => $structure->name])]);
        }
        if ($structure->academicYear->isClosed()) {
            throw ValidationException::withMessages(['structure' => __('fees.year_closed', ['year' => $structure->academicYear->name])]);
        }
    }

    /** Ready for approval: installments, only active heads, and no other structure that would charge the same student the same head. */
    public static function complete(FeeStructure $structure): void
    {
        $items = $structure->items()->with('head')->get();
        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['structure' => __('fees.structure_empty')]);
        }
        $archived = $items->map(fn (FeeStructureItem $i) => $i->head)->filter(fn (FeeHead $h) => $h->archived_at !== null)->pluck('name')->unique()->values()->all();
        if ($archived !== []) {
            throw ValidationException::withMessages(['structure' => __('fees.structure_archived_heads', ['names' => implode(', ', $archived)])]);
        }
        self::noOverlap($structure);
    }

    /** Two approved structures of a year that could both apply to one student never share a fee head. */
    public static function noOverlap(FeeStructure $structure): void
    {
        $mine = Applicability::fromStored($structure->applies_to);
        $heads = $structure->items()->pluck('fee_head_id')->unique()->all();

        $others = FeeStructure::query()->active()->where('academic_year_id', $structure->academic_year_id)->where('status', FeeStructureStatus::Approved->value)
            ->where('id', '<>', $structure->id)->when($structure->replaces_id !== null, fn ($q) => $q->where('id', '<>', $structure->replaces_id))->get();

        foreach ($others as $other) {
            if (! $mine->overlaps(Applicability::fromStored($other->applies_to))) {
                continue;
            }
            $shared = FeeHead::query()->whereIn('id', $other->items()->whereIn('fee_head_id', $heads)->pluck('fee_head_id'))->orderBy('name')->pluck('name')->all();
            if ($shared !== []) {
                throw ValidationException::withMessages(['structure' => __('fees.structure_overlaps', ['other' => $other->name, 'heads' => implode(', ', $shared)])]);
            }
        }
    }
}
