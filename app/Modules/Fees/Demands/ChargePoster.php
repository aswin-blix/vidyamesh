<?php

namespace App\Modules\Fees\Demands;

use App\Modules\Fees\Contracts\Charge;
use App\Modules\Fees\Contracts\Charges;
use App\Modules\Fees\Enums\DemandSource;
use App\Modules\Fees\Enums\DemandStatus;
use App\Modules\Fees\Enums\FeeHeadKind;
use App\Modules\Fees\Models\FeeDemand;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Support\FeeDay;
use App\Modules\Students\Enums\EnrollmentStatus;
use App\Modules\Students\Models\StudentEnrollment;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * The charge posting API (decision 117): a module's charge becomes a due of the student's year
 * (the year holding the day it is owed from), on a charge or fine head, through `Demands`.
 */
final class ChargePoster implements Charges
{
    public function __construct(private readonly Demands $demands) {}

    public function charge(Charge $charge): string
    {
        $head = self::head($charge->feeHead);
        $amount = self::amount($charge->amount);
        $on = $charge->on ?? FeeDay::today();
        $enrollment = StudentEnrollment::query()->where('student_id', $charge->student->id)
            ->where('status', '<>', EnrollmentStatus::Cancelled->value)
            ->whereHas('academicYear', fn ($q) => $q->where('starts_on', '<=', $on->toDateString())->where('ends_on', '>=', $on->toDateString()))
            ->first() ?? throw ValidationException::withMessages(['student' => __('fees.charge_no_year', ['date' => $on->format('d/m/Y')])]);

        return $this->demands->raiseOther([
            'student_id' => $charge->student->id, 'student_enrollment_id' => $enrollment->id, 'academic_year_id' => $enrollment->academic_year_id,
            'head' => $head, 'label' => $charge->label, 'accrual_on' => $on, 'due_on' => $charge->dueOn->max($on), 'amount' => $amount,
            'source' => DemandSource::Charge, 'source_model' => $charge->source,
        ])->ulid;
    }

    public function cancel(Model $source, string $reason): void
    {
        $demand = FeeDemand::query()->where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())
            ->where('status', '<>', DemandStatus::Cancelled->value)->first();
        if ($demand !== null) {
            $this->demands->cancelDue($demand, $reason);
        }
    }

    /** A charge or fine head of the school, not archived. */
    public static function head(string $ulid): FeeHead
    {
        $head = FeeHead::query()->active()->where('ulid', $ulid)->first();
        if ($head === null || ! in_array($head->kind, [FeeHeadKind::Charge, FeeHeadKind::Fine], true)) {
            throw ValidationException::withMessages(['head' => __('fees.charge_head_wrong')]);
        }

        return $head;
    }

    /** A positive amount in rupees and paise. */
    public static function amount(string $amount): string
    {
        try {
            $value = BigDecimal::of($amount);
        } catch (MathException) {
            $value = BigDecimal::zero();
        }
        if (! $value->isPositive() || $value->getScale() > 2) {
            throw ValidationException::withMessages(['amount' => __('fees.charge_amount_invalid')]);
        }

        return (string) $value->toScale(2);
    }
}
