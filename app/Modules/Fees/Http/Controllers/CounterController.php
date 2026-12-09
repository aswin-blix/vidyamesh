<?php

namespace App\Modules\Fees\Http\Controllers;

use App\Modules\Fees\Counter\Counter;
use App\Modules\Fees\Enums\DemandStatus;
use App\Modules\Fees\Enums\PaymentMode;
use App\Modules\Fees\Http\Requests\CloseCounterRequest;
use App\Modules\Fees\Http\Requests\CollectPaymentRequest;
use App\Modules\Fees\Http\Requests\OpenCounterRequest;
use App\Modules\Fees\Models\CashierSession;
use App\Modules\Fees\Models\FeeDemand;
use App\Modules\Fees\Models\FeeSettings;
use App\Modules\Fees\Models\Payment;
use App\Modules\Fees\Models\Receipt;
use App\Modules\Fees\Payments\Advances;
use App\Modules\Fees\Payments\Allocation;
use App\Modules\Fees\Payments\ChequeDetails;
use App\Modules\Fees\Support\FeeDay;
use App\Modules\Guardians\Models\Guardian;
use App\Modules\Guardians\Models\GuardianLink;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\Students\Enums\EnrollmentStatus;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentEnrollment;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Fees → Collect fees (decision 120): the person's counter session, finding a student, the dues
 * of their family that are still to be paid, and taking a payment with its receipt.
 */
class CounterController
{
    public function __construct(private readonly Counter $counter) {}

    /** The person's open session, with what it has taken so far. */
    public function show(Request $request): JsonResponse
    {
        $session = $this->counter->openSession();

        return response()->json(['data' => [
            'session' => $session === null ? null : $this->session($session),
            'can_choose_dues' => (bool) $request->user()?->can('fees.allocation.override'),
        ]]);
    }

    public function open(OpenCounterRequest $request): JsonResponse
    {
        $session = $this->counter->open((string) $request->validated('opening_cash'));

        return response()->json(['data' => ['session' => $this->session($session)]], 201);
    }

    /** Closes the person's session with the cash counted (decision 123); answers the session as closed. */
    public function close(CloseCounterRequest $request): JsonResponse
    {
        /** @var array<string, int|null> $pieces */
        $pieces = $request->validated('denominations');
        $session = $this->counter->close(array_map(fn ($n) => (int) $n, $pieces), $request->validated('reason'));

        return response()->json(['data' => ClosingController::session($session)]);
    }

    /** Students of the current year by name or admission number. */
    public function find(Request $request): JsonResponse
    {
        $text = trim((string) $request->query('q'));
        if (mb_strlen($text) < 2) {
            return response()->json(['data' => []]);
        }
        $like = '%'.addcslashes($text, '%_\\').'%';
        $enrollments = StudentEnrollment::query()->with(['student', 'section.schoolClass', 'section.stream'])
            ->whereHas('academicYear', fn ($q) => $q->where('is_current', true))
            ->where('status', '<>', EnrollmentStatus::Cancelled->value)
            ->whereHas('student', fn ($q) => $q->where(fn ($w) => $w->whereLike('full_name', $like)->orWhereLike('admission_no', $like)))
            ->limit(15)->get()->sortBy(fn (StudentEnrollment $e) => $e->student->full_name)->values();

        return response()->json(['data' => $enrollments->map(fn (StudentEnrollment $e) => [
            'id' => $e->student->ulid, 'name' => $e->student->full_name, 'admission_no' => $e->student->admission_no, 'class' => $e->section->label(),
        ])->all()]);
    }

    /**
     * A student and the brothers and sisters paid for by the same guardian, with their dues still
     * to be paid in every year, in the order a payment settles them, and what can be paid to whom.
     */
    public function family(string $student): JsonResponse
    {
        $model = Student::query()->where('ulid', $student)->firstOrFail();
        $payers = GuardianLink::query()->active()->where('student_id', $model->id)->where('is_fee_payer', true)->pluck('guardian_id');
        $ids = GuardianLink::query()->active()->whereIn('guardian_id', $payers)->where('is_fee_payer', true)->pluck('student_id')->push($model->id)->unique()->values();
        $children = Student::query()->whereIn('id', $ids)->get()->sortBy(fn (Student $s) => [$s->id !== $model->id, $s->full_name])->values();
        $classes = StudentEnrollment::query()->with(['section.schoolClass', 'section.stream'])->whereIn('student_id', $ids)
            ->whereHas('academicYear', fn ($q) => $q->where('is_current', true))->where('status', '<>', EnrollmentStatus::Cancelled->value)->get()->keyBy('student_id');
        $today = FeeDay::today();
        $dues = Allocation::order(FeeDemand::query()->with(['head', 'academicYear'])->whereIn('student_id', $ids)
            ->whereIn('status', [DemandStatus::Open->value, DemandStatus::PartPaid->value])->get(), FeeSettings::current()->allocation_order);
        $entities = LegalEntity::query()->whereIn('id', $dues->pluck('legal_entity_id')->unique())->orderBy('name')->get();
        $banks = BankAccount::query()->whereIn('legal_entity_id', $entities->pluck('id'))->orderBy('bank_name')->get()->groupBy('legal_entity_id');
        $sum = fn (Collection $amounts) => (string) $amounts->reduce(fn (BigDecimal $s, $a) => $s->plus((string) $a), BigDecimal::zero())->toScale(2);

        return response()->json(['data' => [
            'payers' => Guardian::query()->whereIn('id', $payers)->orderBy('full_name')->get()->map(fn (Guardian $g) => ['id' => $g->ulid, 'name' => $g->full_name])->all(),
            'children' => $children->map(fn (Student $s) => [
                'id' => $s->ulid, 'name' => $s->full_name, 'admission_no' => $s->admission_no, 'class' => $classes->get($s->id)?->section->label(),
                'enrollment' => $classes->get($s->id)?->ulid,
            ])->all(),
            'entities' => $entities->map(function (LegalEntity $entity) use ($dues, $children, $banks, $today, $sum) {
                $mine = $dues->where('legal_entity_id', $entity->id)->values();
                $fallen = $mine->filter(fn (FeeDemand $d) => $d->due_on->lte($today));

                return [
                    'id' => $entity->ulid,
                    'name' => $entity->name,
                    'bank_accounts' => $banks->get($entity->id, collect())->map(fn (BankAccount $b) => ['id' => $b->ulid, 'label' => "{$b->bank_name} {$b->maskedNumber()}"])->values()->all(),
                    'due_now' => $sum($fallen->map(fn (FeeDemand $d) => $d->outstanding())),
                    'outstanding' => $sum($mine->map(fn (FeeDemand $d) => $d->outstanding())),
                    'advances' => $children->map(fn (Student $s) => ['student' => $s->ulid, 'balance' => Advances::balance($s->id, $entity->id)])
                        ->filter(fn ($a) => BigDecimal::of($a['balance'])->isPositive())->values()->all(),
                    'dues' => $mine->map(fn (FeeDemand $d) => [
                        'id' => $d->ulid,
                        'student' => $children->firstWhere('id', $d->student_id)?->ulid,
                        'year' => $d->academicYear->name,
                        'head' => $d->head->name,
                        'label' => $d->label,
                        'due_on' => $d->due_on->toDateString(),
                        'outstanding' => $d->outstanding(),
                        'fallen_due' => $d->due_on->lte($today),
                    ])->all(),
                ];
            })->all(),
        ]]);
    }

    public function collect(CollectPaymentRequest $request): JsonResponse
    {
        /** @var array{students: list<string>, entity: string, amount: string, mode: string, bank_account?: ?string, reference?: ?string, cheque_bank?: ?string, cheque_date?: ?string, payer?: ?string, remarks?: ?string, allocate?: ?list<array{due: string, amount: string}>, key: string, language?: ?string} $input */
        $input = $request->validated();
        if (! empty($input['allocate']) && ! $request->user()?->can('fees.allocation.override')) {
            throw ValidationException::withMessages(['allocate' => __('fees.counter.override_needed')]);
        }
        $students = Student::query()->whereIn('ulid', $input['students'])->get()->keyBy('ulid');
        if ($students->count() !== count($input['students'])) {
            throw ValidationException::withMessages(['students' => __('fees.payment_students')]);
        }
        $entity = LegalEntity::query()->where('ulid', $input['entity'])->first() ?? throw ValidationException::withMessages(['entity' => __('fees.counter.entity_unknown')]);
        $mode = PaymentMode::from($input['mode']);
        $bank = empty($input['bank_account']) ? null : BankAccount::query()->where('ulid', $input['bank_account'])->first();
        $payer = empty($input['payer']) ? null : Guardian::query()->where('ulid', $input['payer'])->first();

        $receipt = $this->counter->collect(
            array_map(fn (string $id) => $students[$id], $input['students']), $entity, $input['amount'], $mode, $input['key'],
            $bank, empty($input['reference']) ? null : trim($input['reference']), $payer, $input['remarks'] ?? null,
            empty($input['allocate']) ? null : $input['allocate'], $input['language'] ?? 'en',
            $mode->isCheque() ? new ChequeDetails(trim((string) ($input['cheque_bank'] ?? '')) ?: null,
                empty($input['cheque_date']) ? FeeDay::today() : CarbonImmutable::parse($input['cheque_date'])) : null,
        );

        return response()->json(['data' => ReceiptController::receipt($receipt->load(['payment.legalEntity', 'payment.allocations.demand.student', 'student', 'cancellations']))], 201);
    }

    /** @return array<string, mixed> */
    private function session(CashierSession $session): array
    {
        $summary = Counter::summary($session);
        $collected = array_reduce($summary['totals'], fn (BigDecimal $s, array $t) => $s->plus($t['amount']), BigDecimal::zero());

        return [
            'id' => $session->ulid,
            'opened_at' => $session->opened_at->toIso8601String(),
            'opening_cash' => (string) $session->opening_cash,
            'collected' => (string) $collected->toScale(2),
            'receipts' => array_sum(array_column($summary['totals'], 'count')),
            'by_mode' => array_map(fn (array $t) => $t['amount'], $summary['totals']),
            'counts' => array_map(fn (array $t) => $t['count'], $summary['totals']),
            'expected_cash' => $summary['expected_cash'],
        ];
    }
}
