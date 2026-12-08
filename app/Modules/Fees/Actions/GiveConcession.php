<?php

namespace App\Modules\Fees\Actions;

use App\Modules\Fees\Demands\Demands;
use App\Modules\Fees\Enums\ConcessionMode;
use App\Modules\Fees\Enums\ConcessionStatus;
use App\Modules\Fees\Enums\FeeHeadKind;
use App\Modules\Fees\FeesServiceProvider;
use App\Modules\Fees\Models\ConcessionType;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\StudentConcession;
use App\Modules\Fees\Models\StudentFeeOption;
use App\Modules\Fees\Models\StudentFeePlan;
use App\Modules\Fees\Plans\EnrollmentFacts;
use App\Modules\Fees\Plans\PlanCharges;
use App\Modules\Students\Models\StudentEnrollment;
use App\Platform\Approvals\Approvals;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Asks for a concession for a student (decision 114). The Principal approves one worth more than
 * the workflow's amount (₹5,000 to begin with; each school can change it); one worth less is
 * approved at once. It reduces fees only once approved, when the student's demands follow
 * (decision 116). An approved concession is ended from a day, never changed.
 */
final class GiveConcession
{
    public function __construct(private readonly Approvals $approvals, private readonly Demands $demands) {}

    /** @param  array{type: string, head?: ?string, mode: string, value: string, valid_from: string, valid_to?: ?string, reason: string}  $input */
    public function ask(StudentEnrollment $enrollment, array $input, int $userId): StudentConcession
    {
        $year = $enrollment->academicYear;
        if ($year->isClosed()) {
            throw ValidationException::withMessages(['type' => __('fees.year_closed', ['year' => $year->name])]);
        }
        $type = ConcessionType::query()->active()->where('ulid', $input['type'])->first()
            ?? throw ValidationException::withMessages(['type' => __('fees.concession_type_unknown')]);

        $plans = StudentFeePlan::query()->with('structure.items.head')->where('student_enrollment_id', $enrollment->id)->get()->reject(fn (StudentFeePlan $p) => $p->isVoid());
        $heads = $plans->flatMap(fn (StudentFeePlan $p) => $p->structure->items)->map(fn ($i) => $i->head)
            ->filter(fn (FeeHead $h) => in_array($h->kind, [FeeHeadKind::Recurring, FeeHeadKind::OneTime], true))->keyBy('id');
        if ($heads->isEmpty()) {
            throw ValidationException::withMessages(['type' => __('fees.concession_no_fees')]);
        }
        $head = null;
        if (($input['head'] ?? null) !== null && $input['head'] !== '') {
            $head = $heads->first(fn (FeeHead $h) => $h->ulid === $input['head'])
                ?? throw ValidationException::withMessages(['head' => __('fees.concession_head_unknown')]);
        }

        $mode = ConcessionMode::from($input['mode']);
        if ($mode === ConcessionMode::Percent && BigDecimal::of($input['value'])->isGreaterThan(100)) {
            throw ValidationException::withMessages(['value' => __('fees.concession_percent_max')]);
        }
        $from = CarbonImmutable::parse($input['valid_from']);
        $to = ($input['valid_to'] ?? null) ? CarbonImmutable::parse((string) $input['valid_to']) : $year->ends_on;
        foreach (['valid_from' => $from, 'valid_to' => $to] as $field => $day) {
            if ($day->lt($year->starts_on) || $day->gt($year->ends_on)) {
                throw ValidationException::withMessages([$field => __('fees.option_outside_year', ['year' => $year->name])]);
            }
        }

        return DB::transaction(function () use ($enrollment, $type, $head, $mode, $input, $from, $to, $userId, $plans) {
            $concession = StudentConcession::query()->create([
                'student_enrollment_id' => $enrollment->id, 'concession_type_id' => $type->id, 'fee_head_id' => $head?->id,
                'mode' => $mode, 'value' => (string) BigDecimal::of($input['value'])->toScale(2),
                'valid_from' => $from->toDateString(), 'valid_to' => $to->toDateString(), 'reason' => trim($input['reason']), 'requested_by' => $userId,
            ]);

            // Its worth over the year, on top of the student's other concessions: what decides who approves.
            $worth = $this->worth($enrollment, $plans, $concession);
            if (BigDecimal::of($worth)->isZero()) {
                throw ValidationException::withMessages(['valid_from' => __('fees.concession_nothing')]);
            }
            $this->approvals->request(FeesServiceProvider::CONCESSION_WORKFLOW, $concession,
                __('fees.concession_title', ['type' => $type->name, 'student' => $enrollment->student->full_name]),
                ['student' => $enrollment->student->full_name, 'admission_no' => $enrollment->student->admission_no, 'year' => $enrollment->academicYear->name,
                    'head' => $head === null ? __('fees.concession_all_heads') : $head->name,
                    'concession' => $mode === ConcessionMode::Percent ? "{$concession->value}%" : "₹{$concession->value}", 'reason' => $concession->reason],
                $worth);

            return $concession->refresh();
        });
    }

    /** Done when the request is approved: at once, or by the Principal. */
    public function decide(StudentConcession $concession, bool $approved): void
    {
        if ($concession->status !== ConcessionStatus::Waiting) {
            return;
        }
        $concession->forceFill(['status' => $approved ? ConcessionStatus::Approved : ConcessionStatus::Rejected, 'decided_at' => now()])->save();
        if ($approved) {
            $this->demands->syncEnrollment($concession->student_enrollment_id);
        }
    }

    public function withdrawn(StudentConcession $concession): void
    {
        if ($concession->status === ConcessionStatus::Waiting) {
            $concession->forceFill(['status' => ConcessionStatus::Withdrawn, 'decided_at' => now()])->save();
        }
    }

    /** Stops an approved concession: it reduces nothing that accrues after the last day. */
    public function end(StudentConcession $concession, string $lastDay, string $reason): StudentConcession
    {
        if ($concession->status !== ConcessionStatus::Approved || $concession->ended_on !== null) {
            throw ValidationException::withMessages(['ended_on' => __('fees.concession_not_running')]);
        }
        $day = CarbonImmutable::parse($lastDay);
        if ($day->lt($concession->valid_from->subDay()) || $day->gte($concession->valid_to)) {
            throw ValidationException::withMessages(['ended_on' => __('fees.concession_end_outside', [
                'from' => $concession->valid_from->subDay()->format('d/m/Y'), 'to' => $concession->valid_to->subDay()->format('d/m/Y'),
            ])]);
        }
        DB::transaction(function () use ($concession, $day, $reason) {
            $concession->forceFill(['ended_on' => $day->toDateString(), 'end_reason' => trim($reason)])->save();
            $this->demands->syncEnrollment($concession->student_enrollment_id);
        });

        return $concession;
    }

    /** @param  iterable<StudentFeePlan>  $plans */
    private function worth(StudentEnrollment $enrollment, iterable $plans, StudentConcession $concession): string
    {
        $facts = EnrollmentFacts::load($enrollment->academicYear, [$enrollment->id])->get($enrollment->id);
        if ($facts === null) {
            return '0.00';
        }
        $options = StudentFeeOption::query()->where('student_enrollment_id', $enrollment->id)->get();
        $approved = StudentConcession::query()->where('student_enrollment_id', $enrollment->id)->where('status', ConcessionStatus::Approved->value)->get();
        $candidate = (clone $concession)->forceFill(['status' => ConcessionStatus::Approved]);
        $plans = collect($plans);

        $before = PlanCharges::total(PlanCharges::lines($facts, $plans, $options, $approved), 'concession');
        $after = PlanCharges::total(PlanCharges::lines($facts, $plans, $options, $approved->push($candidate)), 'concession');

        return (string) BigDecimal::of($after)->minus($before)->toScale(2);
    }
}
