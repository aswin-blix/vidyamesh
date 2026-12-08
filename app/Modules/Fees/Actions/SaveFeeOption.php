<?php

namespace App\Modules\Fees\Actions;

use App\Modules\Fees\Demands\Demands;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\FeeStructureItem;
use App\Modules\Fees\Models\StudentFeeOption;
use App\Modules\Fees\Models\StudentFeePlan;
use App\Modules\Students\Models\StudentEnrollment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A student takes an optional fee head of their fee structures, or leaves it (decision 113). One
 * record per student, year and head: its days are changed, it is never deleted. The student's
 * demands follow (decision 116).
 */
final class SaveFeeOption
{
    public function __construct(private readonly Demands $demands) {}

    /** @param  array{head: string, starts_on: string, ends_on?: ?string}  $input */
    public function save(StudentEnrollment $enrollment, array $input): StudentFeeOption
    {
        $year = $enrollment->academicYear;
        if ($year->isClosed()) {
            throw ValidationException::withMessages(['head' => __('fees.year_closed', ['year' => $year->name])]);
        }

        $head = FeeHead::query()->where('ulid', $input['head'])->first();
        $structures = StudentFeePlan::query()->where('student_enrollment_id', $enrollment->id)->get()
            ->reject(fn (StudentFeePlan $p) => $p->isVoid())->pluck('fee_structure_id');
        if ($head === null || ! $head->is_optional
            || ! FeeStructureItem::query()->whereIn('fee_structure_id', $structures)->where('fee_head_id', $head->id)->exists()) {
            throw ValidationException::withMessages(['head' => __('fees.option_not_offered')]);
        }

        $from = CarbonImmutable::parse($input['starts_on']);
        $until = ($input['ends_on'] ?? null) === null ? null : CarbonImmutable::parse((string) $input['ends_on']);
        foreach (['starts_on' => $from, 'ends_on' => $until] as $field => $day) {
            if ($day !== null && ($day->lt($year->starts_on) || $day->gt($year->ends_on))) {
                throw ValidationException::withMessages([$field => __('fees.option_outside_year', ['year' => $year->name])]);
            }
        }

        $option = StudentFeeOption::query()->firstOrNew(['student_enrollment_id' => $enrollment->id, 'fee_head_id' => $head->id]);
        DB::transaction(function () use ($option, $from, $until, $enrollment) {
            $option->fill(['starts_on' => $from->toDateString(), 'ends_on' => $until?->toDateString()])->save();
            $this->demands->syncEnrollment($enrollment->id);
        });

        return $option;
    }
}
