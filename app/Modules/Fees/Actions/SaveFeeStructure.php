<?php

namespace App\Modules\Fees\Actions;

use App\Modules\Fees\Enums\FeeStructureStatus;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\FeeStructure;
use App\Modules\Fees\Models\FeeStructureItem;
use App\Modules\Fees\Plans\FeePlans;
use App\Modules\Fees\Structures\Applicability;
use App\Modules\Fees\Structures\StructureGuard;
use App\Modules\SchoolSetup\Models\AcademicYear;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds, changes, copies, revises, archives and brings back fee structures (decision 112). Only a
 * draft changes. An approved structure is changed through a revision, which replaces it when the
 * Principal approves the revision.
 */
final class SaveFeeStructure
{
    /** @param  array{academic_year: string, name: string, applies_to: array<string, mixed>}  $input */
    public function create(array $input): FeeStructure
    {
        $year = self::openYear($input['academic_year']);
        $structure = new FeeStructure(['academic_year_id' => $year->id, 'name' => trim($input['name']), 'applies_to' => Applicability::fromInput($input['applies_to'])->toStored()]);
        $structure->forceFill(['status' => FeeStructureStatus::Draft]);

        return $this->guard($structure, fn () => $structure->save());
    }

    /** @param  array{name: string, applies_to: array<string, mixed>}  $input */
    public function update(FeeStructure $structure, array $input): FeeStructure
    {
        StructureGuard::editable($structure);
        $structure->fill(['name' => trim($input['name']), 'applies_to' => Applicability::fromInput($input['applies_to'])->toStored()]);

        return $this->guard($structure, fn () => $structure->save());
    }

    /**
     * A new draft in another (or the same) year with this one's students and installments, moved by
     * the months between the two years' starts. Installments of archived heads are left out.
     *
     * @return array{structure: FeeStructure, skipped: list<string>}
     */
    public function copy(FeeStructure $from, string $yearUlid, string $name): array
    {
        $year = self::openYear($yearUlid);
        $months = (int) round($from->academicYear->starts_on->startOfMonth()->diffInMonths($year->starts_on->startOfMonth(), false));
        $copy = new FeeStructure(['academic_year_id' => $year->id, 'name' => trim($name), 'applies_to' => $from->applies_to]);
        $copy->forceFill(['status' => FeeStructureStatus::Draft]);

        $skipped = [];
        $this->guard($copy, function () use ($from, $copy, $year, $months, &$skipped) {
            $copy->save();
            foreach ($from->items()->with('head')->get() as $item) {
                if ($item->head->archived_at !== null) {
                    $skipped[] = $item->head->name;

                    continue;
                }
                $shift = fn ($date) => $date->addMonthsNoOverflow($months)->toDateString();
                $row = ['label' => $item->label, 'period_start' => $shift($item->period_start), 'period_end' => $shift($item->period_end), 'due_on' => $shift($item->due_on)];
                if ($row['period_start'] < $year->starts_on->toDateString() || $row['period_end'] > $year->ends_on->toDateString()) {
                    throw ValidationException::withMessages(['academic_year' => __('fees.copy_outside_year', ['label' => $item->label, 'year' => $year->name])]);
                }
                $copy->items()->create([...$row, 'fee_head_id' => $item->fee_head_id, 'amount' => $item->amount]);
            }
        });

        return ['structure' => $copy, 'skipped' => array_values(array_unique($skipped))];
    }

    /** A draft revision of an approved structure, in the same year; it replaces the structure once approved. */
    public function revise(FeeStructure $structure, string $name): FeeStructure
    {
        if ($structure->isDraft() || $structure->archived_at !== null) {
            throw ValidationException::withMessages(['structure' => __('fees.revise_approved_only')]);
        }
        $open = FeeStructure::query()->active()->where('replaces_id', $structure->id)->first();
        if ($open !== null) {
            throw ValidationException::withMessages(['structure' => __('fees.revision_exists', ['name' => $open->name])]);
        }

        return DB::transaction(function () use ($structure, $name) {
            $copy = $this->copy($structure, $structure->academicYear->ulid, $name)['structure'];
            $copy->forceFill(['replaces_id' => $structure->id])->save();

            return $copy;
        });
    }

    public function archive(FeeStructure $structure): FeeStructure
    {
        if (StructureGuard::waiting($structure)) {
            throw ValidationException::withMessages(['structure' => __('fees.structure_waiting', ['name' => $structure->name])]);
        }
        DB::transaction(function () use ($structure): void {
            $structure->forceFill(['archived_at' => now()])->save();
            // Its students' plans end today (decision 113).
            if ($structure->status === FeeStructureStatus::Approved) {
                app(FeePlans::class)->syncYear($structure->academicYear);
            }
        });

        return $structure;
    }

    public function restore(FeeStructure $structure): FeeStructure
    {
        $structure->forceFill(['archived_at' => null]);

        return $this->guard($structure, function () use ($structure) {
            $structure->save();
            if ($structure->status === FeeStructureStatus::Approved) {
                StructureGuard::noOverlap($structure);
                // Its students' plans start again from today (decision 113).
                app(FeePlans::class)->syncYear($structure->academicYear);
            }
        });
    }

    /** Fee heads whose installments are in a structure that is not archived: such a head stays. */
    public static function headInUse(FeeHead $head): ?string
    {
        return FeeStructure::query()->active()->whereIn('id', FeeStructureItem::query()->where('fee_head_id', $head->id)->select('fee_structure_id'))->orderBy('name')->value('name');
    }

    private static function openYear(string $ulid): AcademicYear
    {
        $year = AcademicYear::query()->where('ulid', $ulid)->first()
            ?? throw ValidationException::withMessages(['academic_year' => __('fees.year_unknown')]);
        if ($year->isClosed()) {
            throw ValidationException::withMessages(['academic_year' => __('fees.year_closed', ['year' => $year->name])]);
        }

        return $year;
    }

    /** @param  callable(): mixed  $save */
    private function guard(FeeStructure $structure, callable $save): FeeStructure
    {
        try {
            DB::transaction(function () use ($save): void {
                $save();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('fees.structure_name_taken', ['name' => $structure->name])]);
        }

        return $structure;
    }
}
