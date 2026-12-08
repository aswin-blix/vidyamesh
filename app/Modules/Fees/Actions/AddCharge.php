<?php

namespace App\Modules\Fees\Actions;

use App\Modules\Fees\Demands\ChargePoster;
use App\Modules\Fees\Demands\Demands;
use App\Modules\Fees\Enums\DemandSource;
use App\Modules\Fees\Models\FeeCharge;
use App\Modules\Fees\Models\FeeDemand;
use App\Modules\Fees\Support\FeeDay;
use App\Modules\Students\Models\StudentEnrollment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A charge added to a student by hand (decision 117): an ID card replaced, an exam fee. Recorded
 * as asked, on a charge or fine head, and raised as a due of the student's year, owed from today;
 * cancelled, while nothing is paid on it, never changed.
 */
final class AddCharge
{
    public function __construct(private readonly Demands $demands) {}

    /** @param  array{head: string, label: string, amount: string, due_on: string, reason: string}  $input */
    public function add(StudentEnrollment $enrollment, array $input, int $userId): FeeDemand
    {
        $year = $enrollment->academicYear;
        if ($year->isClosed()) {
            throw ValidationException::withMessages(['head' => __('fees.year_closed', ['year' => $year->name])]);
        }
        $head = ChargePoster::head($input['head']);
        $amount = ChargePoster::amount($input['amount']);
        $today = FeeDay::today();
        $due = CarbonImmutable::parse($input['due_on']);
        if ($due->lt($today)) {
            throw ValidationException::withMessages(['due_on' => __('fees.charge_due_past')]);
        }

        return DB::transaction(function () use ($enrollment, $head, $amount, $due, $input, $userId, $today) {
            $charge = FeeCharge::query()->create([
                'student_enrollment_id' => $enrollment->id, 'fee_head_id' => $head->id, 'label' => trim($input['label']), 'amount' => $amount,
                'due_on' => $due->toDateString(), 'reason' => trim($input['reason']), 'created_by' => $userId,
            ]);

            return $this->demands->raiseOther([
                'student_id' => $enrollment->student_id, 'student_enrollment_id' => $enrollment->id, 'academic_year_id' => $enrollment->academic_year_id,
                'head' => $head, 'label' => $charge->label, 'accrual_on' => $today, 'due_on' => $due, 'amount' => $amount,
                'source' => DemandSource::Charge, 'source_model' => $charge,
            ]);
        });
    }
}
