<?php

namespace App\Modules\Fees\Http\Controllers;

use App\Modules\Fees\Actions\AddCharge;
use App\Modules\Fees\Actions\AskWaiver;
use App\Modules\Fees\Actions\GiveConcession;
use App\Modules\Fees\Actions\SaveFeeOption;
use App\Modules\Fees\Demands\Demands;
use App\Modules\Fees\Demands\LateFeeAssessment;
use App\Modules\Fees\Enums\AdvanceEntryKind;
use App\Modules\Fees\Enums\ConcessionStatus;
use App\Modules\Fees\Enums\DemandSource;
use App\Modules\Fees\Enums\DemandStatus;
use App\Modules\Fees\Enums\FeeHeadKind;
use App\Modules\Fees\Enums\WaiverStatus;
use App\Modules\Fees\Http\Requests\AddChargeRequest;
use App\Modules\Fees\Http\Requests\AskWaiverRequest;
use App\Modules\Fees\Http\Requests\CancelChargeRequest;
use App\Modules\Fees\Http\Requests\EndConcessionRequest;
use App\Modules\Fees\Http\Requests\GiveConcessionRequest;
use App\Modules\Fees\Http\Requests\SaveFeeOptionRequest;
use App\Modules\Fees\Models\ConcessionType;
use App\Modules\Fees\Models\DemandAdjustment;
use App\Modules\Fees\Models\DemandWaiver;
use App\Modules\Fees\Models\FeeCharge;
use App\Modules\Fees\Models\FeeDemand;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\LateFeeRule;
use App\Modules\Fees\Models\Payment;
use App\Modules\Fees\Models\PaymentAllocation;
use App\Modules\Fees\Models\StudentAdvanceEntry;
use App\Modules\Fees\Models\StudentConcession;
use App\Modules\Fees\Models\StudentFeeOption;
use App\Modules\Fees\Models\StudentFeePlan;
use App\Modules\Fees\Plans\EnrollmentFacts;
use App\Modules\Fees\Plans\PlanCharges;
use App\Modules\Fees\Support\FeeDay;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\Students\Models\StudentEnrollment;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection as Rows;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Fees → Students' fees (decision 113): a section's students with the fee structures that apply
 * to them and what they pay in the year, and one student's installments, worked out from their
 * plans, with the optional fee heads they take and their concessions (decision 114), and the
 * demands raised from them: what is owed, taken off, paid and left (decision 116).
 */
class StudentFeesController
{
    public function index(Request $request): JsonResponse
    {
        $years = AcademicYear::query()->orderByDesc('starts_on')->get();
        $year = $years->firstWhere('ulid', (string) $request->query('year')) ?? $years->firstWhere('is_current', true) ?? $years->first();
        $sections = $year === null ? collect() : Section::query()->with(['schoolClass', 'stream'])->where('academic_year_id', $year->id)->whereNull('archived_at')->get()
            ->sortBy([fn (Section $a, Section $b) => [$a->schoolClass->level, $a->stream?->name, $a->name] <=> [$b->schoolClass->level, $b->stream?->name, $b->name]])->values();
        $section = $sections->firstWhere('ulid', (string) $request->query('section'));

        $rows = [];
        if ($year !== null && $section !== null) {
            $enrollments = StudentEnrollment::query()->with('student')->where('section_id', $section->id)->get()
                ->sortBy([fn (StudentEnrollment $a, StudentEnrollment $b) => [$a->roll_no ?? PHP_INT_MAX, $a->student->full_name] <=> [$b->roll_no ?? PHP_INT_MAX, $b->student->full_name]]);
            $ids = array_values($enrollments->pluck('id')->map(fn ($id) => (int) $id)->all());
            $facts = EnrollmentFacts::load($year, $ids);
            $plans = $this->plans($ids);
            $options = StudentFeeOption::query()->whereIn('student_enrollment_id', $ids)->get()->groupBy('student_enrollment_id');
            $concessions = StudentConcession::query()->whereIn('student_enrollment_id', $ids)->where('status', ConcessionStatus::Approved->value)->get()->groupBy('student_enrollment_id');
            $demands = FeeDemand::query()->whereIn('student_enrollment_id', $ids)->where('status', '<>', DemandStatus::Cancelled->value)->get()->groupBy('student_enrollment_id');
            $arrears = $this->arrearsOf(array_values($enrollments->pluck('student_id')->map(fn ($id) => (int) $id)->all()), $year)->groupBy('student_id');

            foreach ($enrollments as $enrollment) {
                $mine = $plans->get($enrollment->id, new Rows);
                $fact = $facts->get($enrollment->id);
                $lines = $fact === null ? [] : PlanCharges::lines($fact, $mine, $options->get($enrollment->id, collect()), $concessions->get($enrollment->id, collect()));
                $rows[] = [
                    'id' => $enrollment->ulid,
                    'student' => ['name' => $enrollment->student->full_name, 'admission_no' => $enrollment->student->admission_no],
                    'roll_no' => $enrollment->roll_no,
                    'status' => $enrollment->status->value,
                    'left_on' => $enrollment->left_on?->toDateString(),
                    'structures' => $mine->reject(fn (StudentFeePlan $p) => $p->isVoid())->map(fn (StudentFeePlan $p) => $p->structure->name)->unique()->values()->all(),
                    'concession' => PlanCharges::total($lines, 'concession'),
                    'total' => PlanCharges::total($lines),
                    'outstanding' => $this->dues($demands->get($enrollment->id, new Rows))['outstanding'],
                    'arrears' => $this->dues($arrears->get($enrollment->student_id, new Rows))['outstanding'],
                ];
            }
        }

        return response()->json([
            'data' => $rows,
            'meta' => [
                'year' => $year?->ulid,
                'years' => $years->map(fn (AcademicYear $y) => ['id' => $y->ulid, 'name' => $y->name, 'closed' => $y->isClosed()])->values()->all(),
                'section' => $section?->ulid,
                'sections' => $sections->map(fn (Section $s) => ['id' => $s->ulid, 'label' => $s->label()])->all(),
            ],
        ]);
    }

    public function show(string $enrollment): JsonResponse
    {
        return $this->detail($this->enrollment($enrollment));
    }

    public function saveOption(SaveFeeOptionRequest $request, string $enrollment, SaveFeeOption $save): JsonResponse
    {
        $model = $this->enrollment($enrollment);
        /** @var array{head: string, starts_on: string, ends_on?: ?string} $input */
        $input = $request->validated();
        $save->save($model, $input);

        return $this->detail($model);
    }

    public function giveConcession(GiveConcessionRequest $request, string $enrollment, GiveConcession $give): JsonResponse
    {
        $model = $this->enrollment($enrollment);
        /** @var array{type: string, head?: ?string, mode: string, value: string, valid_from: string, valid_to?: ?string, reason: string} $input */
        $input = $request->validated();
        $concession = $give->ask($model, $input, (int) $request->user()?->getAuthIdentifier());
        /** @var array<string, mixed> $page */
        $page = $this->detail($model)->getData(true);

        return response()->json([...$page, 'concession' => ConcessionController::concession($concession->load(['type', 'head']))], 201);
    }

    public function endConcession(EndConcessionRequest $request, string $concession, GiveConcession $give): JsonResponse
    {
        $model = StudentConcession::query()->with('enrollment')->where('ulid', $concession)->firstOrFail();
        $give->end($model, (string) $request->validated('ended_on'), (string) $request->validated('reason'));

        return $this->detail($this->enrollment($model->enrollment->ulid));
    }

    public function addCharge(AddChargeRequest $request, string $enrollment, AddCharge $add): JsonResponse
    {
        $model = $this->enrollment($enrollment);
        /** @var array{head: string, label: string, amount: string, due_on: string, reason: string} $input */
        $input = $request->validated();
        $add->add($model, $input, (int) $request->user()?->getAuthIdentifier());

        return $this->detail($model)->setStatusCode(201);
    }

    /** Only a charge added by hand; another module cancels its own through the charge posting API. */
    public function cancelCharge(CancelChargeRequest $request, string $demand, Demands $demands): JsonResponse
    {
        $model = FeeDemand::query()->with('enrollment')->where('ulid', $demand)->firstOrFail();
        if ($model->source !== DemandSource::Charge || $model->source_type !== (new FeeCharge)->getMorphClass()) {
            throw ValidationException::withMessages(['demand' => __('fees.charge_not_by_hand')]);
        }
        $demands->cancelDue($model, (string) $request->validated('reason'));

        return $this->detail($this->enrollment($model->enrollment->ulid));
    }

    public function askWaiver(AskWaiverRequest $request, string $demand, AskWaiver $ask): JsonResponse
    {
        $model = FeeDemand::query()->with(['enrollment', 'head', 'student'])->where('ulid', $demand)->firstOrFail();
        /** @var array{kind: string, amount: string, reason: string} $input */
        $input = $request->validated();
        $waiver = $ask->ask($model, $input, (int) $request->user()?->getAuthIdentifier());
        /** @var array<string, mixed> $page */
        $page = $this->detail($this->enrollment($model->enrollment->ulid))->getData(true);

        return response()->json([...$page, 'waiver' => ['id' => $waiver->ulid, 'status' => $waiver->status->value]], 201);
    }

    private function enrollment(string $ulid): StudentEnrollment
    {
        return StudentEnrollment::query()->with(['student', 'academicYear', 'section.schoolClass', 'section.stream'])->where('ulid', $ulid)->firstOrFail();
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<array-key, Rows<int, StudentFeePlan>>
     */
    private function plans(array $ids): Collection
    {
        return StudentFeePlan::query()->with(['structure.items.head'])->whereIn('student_enrollment_id', $ids)->orderBy('starts_on')->orderBy('id')->get()->groupBy('student_enrollment_id');
    }

    private function detail(StudentEnrollment $enrollment): JsonResponse
    {
        $year = $enrollment->academicYear;
        $facts = EnrollmentFacts::load($year, [$enrollment->id])->get($enrollment->id);
        $plans = $this->plans([$enrollment->id])->get($enrollment->id, new Rows);
        $options = StudentFeeOption::query()->with('head')->where('student_enrollment_id', $enrollment->id)->get();
        $concessions = StudentConcession::query()->with(['type', 'head'])->where('student_enrollment_id', $enrollment->id)->orderBy('id')->get();
        $lines = $facts === null ? [] : PlanCharges::lines($facts, $plans, $options, $concessions);
        $demands = FeeDemand::query()->with(['head', 'adjustments.concession.type', 'waivers', 'allocations.payment', 'allocations.advanceEntry'])->where('student_enrollment_id', $enrollment->id)->get()
            ->sortBy([fn (FeeDemand $a, FeeDemand $b) => [$a->due_on->toDateString(), $a->head->allocation_priority, $a->id] <=> [$b->due_on->toDateString(), $b->head->allocation_priority, $b->id]])->values();

        // The year's late fee rules, for what an overdue installment would be charged if assessed today.
        $rules = LateFeeRule::query()->active()->where('academic_year_id', $year->id)->orderBy('id')->get();
        $lateFees = $demands->where('source', DemandSource::LateFee)->where('status', '<>', DemandStatus::Cancelled)->keyBy('source_id');

        // The optional heads of the student's structures, taken or not.
        $offered = $plans->reject(fn (StudentFeePlan $p) => $p->isVoid())->flatMap(fn (StudentFeePlan $p) => $p->structure->items)
            ->map(fn ($item) => $item->head)->filter(fn ($head) => $head->is_optional)->unique('id')->sortBy('sort_order')->values();

        return response()->json(['data' => [
            'id' => $enrollment->ulid,
            'student' => ['id' => $enrollment->student->ulid, 'name' => $enrollment->student->full_name, 'admission_no' => $enrollment->student->admission_no],
            'year' => ['id' => $year->ulid, 'name' => $year->name, 'closed' => $year->isClosed(), 'starts_on' => $year->starts_on->toDateString(), 'ends_on' => $year->ends_on->toDateString()],
            'section' => $enrollment->section->label(),
            'status' => $enrollment->status->value,
            'joined_on' => $facts?->joinedOn->toDateString(),
            'left_on' => $enrollment->left_on?->toDateString(),
            'is_new' => $facts?->isNew,
            'is_rte' => $facts?->isRte,
            'plans' => $plans->map(fn (StudentFeePlan $p) => [
                'id' => $p->ulid,
                'structure' => ['id' => $p->structure->ulid, 'name' => $p->structure->name],
                'basis' => $p->basis->value,
                'starts_on' => $p->starts_on->toDateString(),
                'ends_on' => $p->ends_on?->toDateString(),
                'void' => $p->isVoid(),
            ])->values()->all(),
            'lines' => array_map(fn (array $l) => [
                'id' => $l['item']->ulid,
                'plan' => $l['plan']->ulid,
                'head' => ['id' => $l['item']->head->ulid, 'name' => $l['item']->head->name],
                'label' => $l['item']->label,
                'period_start' => $l['item']->period_start->toDateString(),
                'period_end' => $l['item']->period_end->toDateString(),
                'due_on' => $l['item']->due_on->toDateString(),
                'amount' => (string) $l['item']->amount,
                'charged' => $l['amount'],
                'concession' => $l['concession'],
                'net' => $l['net'],
                'reason' => $l['reason'],
                'months' => $l['months'],
            ], $lines),
            'gross' => PlanCharges::total($lines, 'amount'),
            'concession' => PlanCharges::total($lines, 'concession'),
            'total' => PlanCharges::total($lines),
            'concessions' => $concessions->map(fn (StudentConcession $c) => ConcessionController::concession($c))->values()->all(),
            'demands' => $demands->map(fn (FeeDemand $d) => $this->demand($d, $rules, $lateFees))->values()->all(),
            // Charge and fine heads, for a charge added by hand.
            'charge_heads' => FeeHead::query()->active()->whereIn('kind', [FeeHeadKind::Charge->value, FeeHeadKind::Fine->value])->orderBy('name')->get()
                ->map(fn (FeeHead $h) => ['id' => $h->ulid, 'name' => $h->name])->values()->all(),
            'dues' => $this->dues($demands->where('status', '<>', DemandStatus::Cancelled)),
            // Earlier years' dues still to be paid (decision 119): they stay in their year, and payments settle them first.
            'arrears' => $this->arrears($enrollment),
            // Money received, the advance balance and deposits held (decision 118).
            ...$this->money($enrollment, $demands),
            // The kinds of concession to choose from, and the heads a concession can be on.
            'concession_types' => ConcessionType::query()->active()->orderBy('name')->get()->map(fn (ConcessionType $t) => [
                'id' => $t->ulid, 'name' => $t->name, 'default_mode' => $t->default_mode?->value, 'default_value' => $t->default_value === null ? null : (string) $t->default_value,
            ])->all(),
            'concession_heads' => $plans->reject(fn (StudentFeePlan $p) => $p->isVoid())->flatMap(fn (StudentFeePlan $p) => $p->structure->items)
                ->map(fn ($item) => $item->head)->filter(fn ($head) => in_array($head->kind, [FeeHeadKind::Recurring, FeeHeadKind::OneTime], true))
                ->unique('id')->sortBy('allocation_priority')->map(fn ($head) => ['id' => $head->ulid, 'name' => $head->name])->values()->all(),
            'options' => $offered->map(function ($head) use ($options) {
                $option = $options->firstWhere('fee_head_id', $head->id);

                return [
                    'head' => ['id' => $head->ulid, 'name' => $head->name],
                    'taken' => $option !== null,
                    'starts_on' => $option?->starts_on->toDateString(),
                    'ends_on' => $option?->ends_on?->toDateString(),
                ];
            })->all(),
        ]]);
    }

    /**
     * @param  Collection<int, LateFeeRule>  $rules
     * @param  Collection<int, FeeDemand>  $lateFees  the student's, by the installment they are on
     * @return array<string, mixed>
     */
    private function demand(FeeDemand $d, Collection $rules, Collection $lateFees): array
    {
        $today = FeeDay::today();
        $estimate = $d->source === DemandSource::Structure && $d->due_on->lt($today) ? LateFeeAssessment::amount($rules, $d, $today) : null;

        return [
            'id' => $d->ulid,
            'head' => ['id' => $d->head->ulid, 'name' => $d->head->name],
            'label' => $d->label,
            'period_start' => $d->period_start?->toDateString(),
            'period_end' => $d->period_end?->toDateString(),
            'accrual_on' => $d->accrual_on->toDateString(),
            'due_on' => $d->due_on->toDateString(),
            'amount' => (string) $d->amount,
            'adjusted' => (string) $d->adjusted_amount,
            'paid' => (string) $d->paid_amount,
            'outstanding' => $d->outstanding(),
            'status' => $d->status->value,
            'source' => $d->source->value,
            'head_kind' => $d->head->kind->value,
            // What its rule would charge if late fees were assessed today, and the late fee already charged on it.
            'late_fee_estimate' => $estimate[1] ?? null,
            'late_fee' => $lateFees->has($d->id) ? (string) $lateFees[$d->id]->amount : null,
            'by_hand' => $d->source === DemandSource::Charge && $d->source_type === (new FeeCharge)->getMorphClass(),
            'waiting' => $d->waivers->firstWhere('status', WaiverStatus::Waiting)?->kind->value,
            'overdue' => $d->status !== DemandStatus::Cancelled && $d->due_on->lt($today) && BigDecimal::of($d->outstanding())->isPositive(),
            // In the books: posted; accrued with no entry (cash basis, or before the books start); not yet due to accrue; or waiting for the books.
            'books' => match (true) {
                $d->accrual_entry_id !== null => 'posted',
                $d->accrued_at !== null => 'none',
                $d->accrual_on->gt($today) => 'later',
                default => 'waiting',
            },
            'cancelled_at' => $d->cancelled_at?->toIso8601String(),
            'cancel_reason' => $d->cancel_reason,
            'payments' => $d->allocations->map(fn (PaymentAllocation $a) => [
                'id' => $a->ulid, 'amount' => (string) $a->amount,
                // A row taking back a cancelled receipt's money is "cancelled", on the day it was (decision 121).
                'from' => match (true) {
                    $a->reverses_allocation_id !== null => 'cancelled',
                    $a->payment_id !== null => 'payment',
                    default => 'advance',
                },
                'mode' => $a->payment?->mode->value,
                'reference' => $a->payment?->reference_no,
                'on' => $a->reverses_allocation_id === null && $a->payment !== null ? $a->payment->received_on->toDateString() : $a->created_at->setTimezone('Asia/Kolkata')->toDateString(),
            ])->values()->all(),
            'requests' => $d->waivers->map(fn (DemandWaiver $w) => [
                'id' => $w->ulid, 'kind' => $w->kind->value, 'amount' => (string) $w->amount, 'reason' => $w->reason, 'status' => $w->status->value,
                'created_at' => $w->created_at->toIso8601String(),
            ])->values()->all(),
            'adjustments' => $d->adjustments->map(fn (DemandAdjustment $a) => [
                'id' => $a->ulid, 'kind' => $a->kind->value, 'amount' => (string) $a->amount, 'reason' => $a->reason,
                'concession' => $a->concession?->type->name,
                'reverses' => $a->reverses_id === null ? null : $d->adjustments->firstWhere('id', $a->reverses_id)?->ulid,
                'created_at' => $a->created_at->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * The payments that settled this year's dues or were made for the student in it, each with
     * what it settled and what it left over; the advance balance with each entity and how it
     * moved; and the refundable deposits paid (decision 118).
     *
     * @param  Collection<int, FeeDemand>  $demands  the year's, with their allocations
     * @return array<string, mixed>
     */
    private function money(StudentEnrollment $enrollment, Collection $demands): array
    {
        $year = $enrollment->academicYear;
        $student = $enrollment->student;
        $paymentIds = $demands->flatMap(fn (FeeDemand $d) => $d->allocations->pluck('payment_id'))->filter()->unique()->values()->all();
        $payments = Payment::query()->with(['allocations.demand.head', 'allocations.demand.student', 'advanceEntries', 'payer', 'legalEntity', 'receipt', 'reversal', 'cheque'])
            ->where(fn ($q) => $q->whereIn('id', $paymentIds)->orWhere(fn ($q) => $q->where('student_id', $student->id)
                ->whereBetween('received_on', [$year->starts_on->toDateString(), $year->ends_on->toDateString()])))
            ->orderByDesc('received_on')->orderByDesc('id')->get();

        $entries = StudentAdvanceEntry::query()->with(['legalEntity', 'payment', 'allocations.demand'])->where('student_id', $student->id)->orderBy('id')->get();
        $deposits = FeeDemand::query()->with('head')->where('student_id', $student->id)->where('status', '<>', DemandStatus::Cancelled->value)
            ->whereHas('head', fn ($q) => $q->where('kind', FeeHeadKind::Deposit->value))->where('paid_amount', '>', 0)->get();
        $sum = fn (iterable $amounts) => (string) collect($amounts)->reduce(fn (BigDecimal $s, $a) => $s->plus((string) $a), BigDecimal::zero())->toScale(2);

        return [
            'payments' => $payments->map(fn (Payment $p) => [
                'id' => $p->ulid,
                'received_on' => $p->received_on->toDateString(),
                'mode' => $p->mode->value,
                'reference' => $p->reference_no,
                'amount' => (string) $p->amount,
                'entity' => $p->legalEntity->name,
                'payer' => $p->payer?->full_name,
                'family' => $p->allocations->pluck('student_id')->push($p->student_id)->unique()->count() > 1,
                'in_books' => $p->in_books,
                // Its receipt (decision 120); the demo's earlier payments and online ones (M5) may have none.
                'receipt' => $p->receipt === null ? null : ['id' => $p->receipt->ulid, 'number' => $p->receipt->receipt_no, 'status' => $p->receipt->status],
                'cancelled_on' => $p->reversal?->reversed_on->toDateString(),
                // A cheque's place in the register (decision 122): bounced, or not yet cleared.
                'bounced' => $p->reversal?->cheque_id !== null,
                'cheque_status' => $p->cheque?->status,
                'settled' => $p->allocations->whereNull('reverses_allocation_id')->map(fn (PaymentAllocation $a) => [
                    'student' => $a->demand->student->full_name, 'mine' => $a->student_id === $student->id,
                    'head' => $a->demand->head->name, 'label' => $a->demand->label, 'amount' => (string) $a->amount,
                ])->values()->all(),
                'to_advance' => $sum($p->advanceEntries->where('kind', AdvanceEntryKind::Credit)->pluck('amount')),
            ])->values()->all(),
            'advances' => $entries->groupBy('legal_entity_id')->map(fn (Collection $mine) => [
                'entity' => $mine->firstOrFail()->legalEntity->name,
                'balance' => (string) $mine->sortByDesc('id')->firstOrFail()->balance_after,
                'entries' => $mine->reverse()->map(fn (StudentAdvanceEntry $e) => [
                    'id' => $e->ulid, 'kind' => $e->kind->value, 'amount' => (string) $e->amount, 'balance_after' => (string) $e->balance_after,
                    'on' => $e->kind === AdvanceEntryKind::Credit && $e->payment !== null ? $e->payment->received_on->toDateString() : $e->created_at->setTimezone('Asia/Kolkata')->toDateString(),
                    'dues' => $e->allocations->map(fn (PaymentAllocation $a) => $a->demand->label)->values()->all(),
                ])->values()->all(),
            ])->values()->all(),
            'deposits' => [
                'total' => $sum($deposits->pluck('paid_amount')),
                'heads' => $deposits->map(fn (FeeDemand $d) => ['head' => $d->head->name, 'label' => $d->label, 'paid' => (string) $d->paid_amount])->values()->all(),
            ],
        ];
    }

    /**
     * The student's dues of years before this one that are still to be paid, oldest first.
     *
     * @return array{dues: list<array<string, mixed>>, outstanding: string}
     */
    private function arrears(StudentEnrollment $enrollment): array
    {
        $dues = $this->arrearsOf([$enrollment->student_id], $enrollment->academicYear)->load(['head', 'academicYear'])
            ->sortBy([fn (FeeDemand $a, FeeDemand $b) => [$a->due_on->toDateString(), $a->head->allocation_priority, $a->id] <=> [$b->due_on->toDateString(), $b->head->allocation_priority, $b->id]])->values();

        return [
            'dues' => array_values($dues->map(fn (FeeDemand $d) => [
                'id' => $d->ulid,
                'year' => $d->academicYear->name,
                'head' => $d->head->name,
                'label' => $d->label,
                'due_on' => $d->due_on->toDateString(),
                'amount' => (string) $d->amount,
                'adjusted' => (string) $d->adjusted_amount,
                'paid' => (string) $d->paid_amount,
                'outstanding' => $d->outstanding(),
            ])->all()),
            'outstanding' => $this->dues($dues)['outstanding'],
        ];
    }

    /**
     * Dues of these students in years that started before this one, with something left to pay.
     *
     * @param  list<int>  $studentIds
     * @return Rows<int, FeeDemand>
     */
    private function arrearsOf(array $studentIds, AcademicYear $year): Rows
    {
        return FeeDemand::query()->whereIn('student_id', $studentIds)
            ->whereIn('status', [DemandStatus::Open->value, DemandStatus::PartPaid->value])
            ->whereHas('academicYear', fn ($q) => $q->where('starts_on', '<', $year->starts_on->toDateString()))
            ->get();
    }

    /**
     * What the demands come to: owed, taken off, paid, left, and left of what is past its due date.
     *
     * @param  Collection<int, FeeDemand>  $demands  not cancelled
     * @return array{amount: string, adjusted: string, paid: string, outstanding: string, overdue: string}
     */
    private function dues(Collection $demands): array
    {
        $today = FeeDay::today();
        $sum = fn (callable $of, ?callable $where = null) => (string) $demands->filter($where ?? fn () => true)
            ->reduce(fn (BigDecimal $s, FeeDemand $d) => $s->plus($of($d)), BigDecimal::zero())->toScale(2);

        return [
            'amount' => $sum(fn (FeeDemand $d) => $d->amount),
            'adjusted' => $sum(fn (FeeDemand $d) => $d->adjusted_amount),
            'paid' => $sum(fn (FeeDemand $d) => $d->paid_amount),
            'outstanding' => $sum(fn (FeeDemand $d) => $d->outstanding()),
            'overdue' => $sum(fn (FeeDemand $d) => $d->outstanding(), fn (FeeDemand $d) => $d->due_on->lt($today)),
        ];
    }
}
