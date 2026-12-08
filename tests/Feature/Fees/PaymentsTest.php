<?php

use App\Modules\Books\Models\JournalEntry;
use App\Modules\Books\Models\JournalLine;
use App\Modules\Fees\Demands\Demands;
use App\Modules\Fees\Enums\PaymentMode;
use App\Modules\Fees\Models\FeeDemand;
use App\Modules\Fees\Models\Payment;
use App\Modules\Fees\Models\PaymentAllocation;
use App\Modules\Fees\Models\StudentAdvanceEntry;
use App\Modules\Fees\Payments\Advances;
use App\Modules\Fees\Payments\PaymentRequest;
use App\Modules\Fees\Payments\Payments;
use App\Modules\Guardians\Models\Guardian;
use App\Modules\SchoolSetup\Enums\LegalEntityKind;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentEnrollment;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/*
| Payments, their allocation and the advance balance (decision 118, Phase 4a M3 part C; document
| 10, Sections 3.5 and 5): money settles the dues fallen due in the school's order or as chosen,
| what is left over is the student's advance, applied as dues fall due, and each step is in the
| books in the same transaction.
*/

require_once __DIR__.'/FeesHelpers.php';

beforeEach(function () {
    $this->seedPeople();
    $this->travelTo(now()->setDate(2026, 12, 7)->setTime(10, 0));
    $this->giveRoles($this->priya, $this->chennai, ['accountant', 'school_admin']);
    $this->switchModule($this->chennai, 'fees');
    $this->browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $this->setup = structuresSetup($this, $this->browser);
    $this->sections = asChennaiAccountant($this, fn () => Section::query()->pluck('ulid', 'name')->all());
});

/** Records a payment for students (by enrollment ID) to the trust, as the counter or the gateway would. */
function pay(TestCase $t, array $enrollments, string $amount, PaymentMode $mode = PaymentMode::Cash, array $more = []): Payment
{
    return asChennaiAccountant($t, function () use ($enrollments, $amount, $mode, $more) {
        $students = array_map(fn (string $e) => StudentEnrollment::query()->where('ulid', $e)->firstOrFail()->student, $enrollments);

        return app(Payments::class)->receive(new PaymentRequest(
            students: $students,
            entity: $more['entity'] ?? LegalEntity::query()->where('name', 'Sri Vidya Educational Trust')->firstOrFail(),
            amount: $amount,
            mode: $mode,
            receivedOn: $more['on'] ?? CarbonImmutable::parse(now('Asia/Kolkata')->toDateString()),
            idempotencyKey: $more['key'] ?? (string) str()->ulid(),
            bankAccountId: $more['bank'] ?? null,
            reference: array_key_exists('reference', $more) ? $more['reference'] : ($mode === PaymentMode::Cash ? null : '004512'),
            payer: $more['payer'] ?? null,
            allocate: $more['allocate'] ?? null,
        ));
    });
}

/** The trust's journal entries for payments and advances: date, then each line as "code debit credit". */
function moneyJournal(TestCase $t): array
{
    return asChennaiAccountant($t, fn () => JournalEntry::query()->with(['lines' => fn ($q) => $q->orderBy('id'), 'lines.account'])
        ->whereIn('source_type', [(new Payment)->getMorphClass(), (new StudentAdvanceEntry)->getMorphClass()])->orderBy('id')->get()
        ->map(fn (JournalEntry $e) => $e->entry_date->format('d/m/Y').' '.$e->lines->map(fn (JournalLine $l) => "{$l->account->code} {$l->debit} {$l->credit}")->implode(', '))->all());
}

/** A student's dues as "head label: paid / outstanding status". */
function paidOf(TestCase $t, string $enrollment): array
{
    return collect($t->browser->get("/api/v1/fees/students/{$enrollment}")->assertOk()->json('data.demands'))
        ->map(fn ($d) => "{$d['head']['name']} {$d['label']}: {$d['paid']} / {$d['outstanding']} {$d['status']}")->all();
}

/** An account's balance in the trust's books, debits less credits. */
function trustBalance(TestCase $t, string $code): string
{
    return asChennaiAccountant($t, fn () => (string) JournalLine::query()->whereHas('account', fn ($q) => $q->where('code', $code))->get()
        ->reduce(fn ($sum, JournalLine $l) => $sum->plus($l->debit)->minus($l->credit), BigDecimal::zero())->toScale(2));
}

it('settles the dues fallen due in order, keeps the rest as an advance, and applies it when the next due falls due', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly'], ['Admission Fee', '15000', 'annual'], ['Caution Deposit', '5000', 'annual']]);

    // Fallen due: admission, deposit and three quarters, ₹56,000. A cheque of ₹60,000 settles them; ₹4,000 is her advance.
    $payment = pay($this, [$kavya], '60000', PaymentMode::Cheque, ['reference' => '004512']);
    expect($payment->in_books)->toBeTrue();
    expect(paidOf($this, $kavya))->toBe([
        'Admission Fee One-time: 15000.00 / 0.00 paid',
        'Caution Deposit One-time: 5000.00 / 0.00 paid',
        'Tuition Fee Quarter 1: 12000.00 / 0.00 paid',
        'Tuition Fee Quarter 2: 12000.00 / 0.00 paid',
        'Tuition Fee Quarter 3: 12000.00 / 0.00 paid',
        'Tuition Fee Quarter 4: 0.00 / 12000.00 open',
    ]);
    // Cheques in Hand 60,000; Fees Receivable 56,000; Advance Fees from Students 4,000.
    expect(moneyJournal($this))->toBe(['07/12/2026 1310 60000.00 0.00, 1410 0.00 56000.00, 2110 0.00 4000.00']);
    expect(receivable($this))->toBe('0.00');

    $page = $b->get("/api/v1/fees/students/{$kavya}")->json('data');
    expect($page['payments'])->toHaveCount(1)
        ->and($page['payments'][0])->toMatchArray(['amount' => '60000.00', 'mode' => 'cheque', 'reference' => '004512', 'to_advance' => '4000.00', 'family' => false, 'in_books' => true])
        ->and($page['advances'][0])->toMatchArray(['entity' => 'Sri Vidya Educational Trust', 'balance' => '4000.00'])
        ->and($page['deposits']['total'])->toBe('5000.00')
        ->and($page['dues']['paid'])->toBe('56000.00')
        ->and(collect($page['demands'])->firstWhere('label', 'Quarter 1')['payments'][0])->toMatchArray(['amount' => '12000.00', 'from' => 'payment', 'mode' => 'cheque']);

    // The night after Quarter 4 falls due (10 January), the advance takes ₹4,000 off it.
    $this->travelTo(CarbonImmutable::parse('2027-01-10 22:00', 'Asia/Kolkata'));
    asNightlyRun($this, function () {
        app(Demands::class)->accrueDue();
        expect(app(Advances::class)->applyDue())->toBe(1);
        expect(app(Advances::class)->applyDue())->toBe(0);
    });
    $b = $this->browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    expect(paidOf($this, $kavya)[5])->toBe('Tuition Fee Quarter 4: 4000.00 / 8000.00 part_paid');
    expect(moneyJournal($this)[1])->toBe('10/01/2027 2110 4000.00 0.00, 1410 0.00 4000.00');
    expect(trustBalance($this, '2110'))->toBe('0.00')->and(receivable($this))->toBe('8000.00');
    expect($b->get("/api/v1/fees/students/{$kavya}")->json('data.advances.0'))->toMatchArray(['balance' => '0.00'])
        ->and($b->get("/api/v1/fees/students/{$kavya}")->json('data.advances.0.entries.0'))->toMatchArray(['kind' => 'debit', 'amount' => '4000.00', 'dues' => ['Quarter 4']]);
});

it('settles in the school\'s order, or as chosen, holding money for a due not yet accrued until it accrues', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly'], ['Computer Fee', '6000', 'annual']]);

    // Oldest due date first: Quarter 1 and the Computer Fee (both 10 April; tuition's priority is lower), then Quarter 2.
    pay($this, [$kavya], '30000');
    expect(array_slice(paidOf($this, $kavya), 0, 4))->toBe([
        'Tuition Fee Quarter 1: 12000.00 / 0.00 paid',
        'Computer Fee Annual: 6000.00 / 0.00 paid',
        'Tuition Fee Quarter 2: 12000.00 / 0.00 paid',
        'Tuition Fee Quarter 3: 0.00 / 12000.00 open',
    ]);

    // Fee head priority first: tuition before the Computer Fee.
    $b->get('/api/v1/fees/heads')->assertJsonPath('data.allocation_order', 'due_date');
    $b->put('/api/v1/fees/settings', ['allocation_order' => 'priority'])->assertOk()->assertJsonPath('data.allocation_order', 'priority');
    $b->put('/api/v1/fees/settings', ['allocation_order' => 'random'])->assertStatus(422)->assertJsonValidationErrors('allocation_order');
    $arun = admitTo($b, $this->sections['A'], 'Arun Kumar', '2026-04-01');
    pay($this, [$arun], '30000');
    expect(array_slice(paidOf($this, $arun), 0, 4))->toBe([
        'Tuition Fee Quarter 1: 12000.00 / 0.00 paid',
        'Computer Fee Annual: 0.00 / 6000.00 open',
        'Tuition Fee Quarter 2: 12000.00 / 0.00 paid',
        'Tuition Fee Quarter 3: 6000.00 / 6000.00 part_paid',
    ]);

    // Chosen: the rest of Quarter 3 and all of Quarter 4, which has not accrued: held as Fees Received in Advance (2120).
    $dues = collect($b->get("/api/v1/fees/students/{$arun}")->json('data.demands'))->pluck('id', 'label');
    pay($this, [$arun], '18000', PaymentMode::Neft, ['bank' => asChennaiAccountant($this, fn () => BankAccount::query()->firstOrFail()->id), 'reference' => 'SBIN226341234567',
        'allocate' => [['due' => $dues['Quarter 3'], 'amount' => '6000'], ['due' => $dues['Quarter 4'], 'amount' => '12000']]]);
    expect(moneyJournal($this)[2])->toBe('07/12/2026 1211 18000.00 0.00, 1410 0.00 6000.00, 2120 0.00 12000.00')
        ->and(asChennaiAccountant($this, fn () => PaymentAllocation::query()->where('before_accrual', true)->sum('amount')))->toEqual('12000.00');

    // Choosing wrongly is refused, and nothing is recorded.
    $kavyaDues = collect($b->get("/api/v1/fees/students/{$kavya}")->json('data.demands'))->pluck('id', 'label');
    $refused = fn (array $allocate, string $amount = '5000') => expect(fn () => pay($this, [$arun], $amount, more: ['allocate' => $allocate]))->toThrow(ValidationException::class);
    $refused([['due' => $kavyaDues['Quarter 3'], 'amount' => '100']]);
    $refused([['due' => $dues['Quarter 1'], 'amount' => '100']]);
    $refused([['due' => $dues['Annual'], 'amount' => '6000.01']], '7000');
    $refused([['due' => $dues['Annual'], 'amount' => '6000']], '5000');
    expect(asChennaiAccountant($this, fn () => Payment::query()->count()))->toBe(3);

    // When Quarter 4 accrues on 1 January, what was paid ahead comes out of Fees Received in Advance, not the receivable.
    $this->travelTo(CarbonImmutable::parse('2027-01-01 10:00', 'Asia/Kolkata'));
    asNightlyRun($this, fn () => app(Demands::class)->accrueDue());
    expect(collect(feeJournal($this))->last())->toBe('01/01/2027 2120 12000.00 0.00, 4110 0.00 12000.00')
        ->and(trustBalance($this, '2120'))->toBe('0.00');
});

it('takes one payment for a family, settling the children\'s dues as one list, each in the books under their own name', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    $nila = admitTo($b, $this->sections['B'], 'Nila Murugan', '2026-06-15');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    [$kavyaStudent, $nilaStudent] = asChennaiAccountant($this, fn () => array_map(fn ($e) => StudentEnrollment::query()->where('ulid', $e)->firstOrFail()->student->ulid, [$kavya, $nila]));
    $family = $b->post("/api/v1/guardians/students/{$kavyaStudent}", ['relation' => 'father', 'new' => ['full_name' => 'R. Murugan', 'mobile' => '98400 12345', 'language' => 'ta']])->assertCreated();
    $father = $family->json('data.guardians.0.guardian.id');
    $b->post("/api/v1/guardians/students/{$nilaStudent}", ['relation' => 'father', 'guardian' => $father])->assertCreated();
    $payer = asChennaiAccountant($this, fn () => Guardian::query()->where('ulid', $father)->firstOrFail());

    // Without the guardian who pays, or with one not linked to both, a family payment is refused.
    expect(fn () => pay($this, [$kavya, $nila], '50000'))->toThrow(ValidationException::class);
    $mother = $b->post("/api/v1/guardians/students/{$kavyaStudent}", ['relation' => 'mother', 'new' => ['full_name' => 'S. Lakshmi', 'mobile' => '98400 99999', 'language' => 'ta']])->assertCreated();
    $other = asChennaiAccountant($this, fn () => Guardian::query()->where('full_name', 'S. Lakshmi')->firstOrFail());
    expect(fn () => pay($this, [$kavya, $nila], '50000', more: ['payer' => $other]))->toThrow(ValidationException::class);

    // Kavya owes Quarters 1 to 3 (₹36,000); Nila joined in June: Quarter 1 for June (₹4,000), Quarters 2 and 3. Oldest due first, across both.
    pay($this, [$kavya, $nila], '70000', PaymentMode::UpiQr, ['payer' => $payer, 'bank' => asChennaiAccountant($this, fn () => BankAccount::query()->firstOrFail()->id), 'reference' => 'UPI 6123 4521 0098']);
    expect(paidOf($this, $kavya))->toBe([
        'Tuition Fee Quarter 1: 12000.00 / 0.00 paid',
        'Tuition Fee Quarter 2: 12000.00 / 0.00 paid',
        'Tuition Fee Quarter 3: 12000.00 / 0.00 paid',
        'Tuition Fee Quarter 4: 0.00 / 12000.00 open',
    ])->and(paidOf($this, $nila))->toBe([
        'Tuition Fee Quarter 1: 4000.00 / 0.00 paid',
        'Tuition Fee Quarter 2: 12000.00 / 0.00 paid',
        'Tuition Fee Quarter 3: 12000.00 / 0.00 paid',
        'Tuition Fee Quarter 4: 0.00 / 12000.00 open',
    ]);
    // ₹6,000 is left over, Kavya's advance. One entry a child, each naming them on the receivable.
    expect(moneyJournal($this))->toBe([
        '07/12/2026 1211 42000.00 0.00, 1410 0.00 36000.00, 2110 0.00 6000.00',
        '07/12/2026 1211 28000.00 0.00, 1410 0.00 28000.00',
    ]);
    $parties = asChennaiAccountant($this, fn () => JournalLine::query()->whereHas('account', fn ($q) => $q->where('code', '1410'))->whereIn('journal_entry_id', JournalEntry::query()->where('source_type', (new Payment)->getMorphClass())->pluck('id'))
        ->get()->map(fn (JournalLine $l) => Student::query()->find($l->party_id)?->full_name)->all());
    expect($parties)->toBe(['Kavya Murugan', 'Nila Murugan']);
    $page = $b->get("/api/v1/fees/students/{$nila}")->json('data');
    expect($page['payments'][0])->toMatchArray(['family' => true, 'payer' => 'R. Murugan', 'amount' => '70000.00', 'to_advance' => '6000.00'])
        ->and($page['advances'])->toBe([]);
});

it('records a payment once for its key, and refuses one it cannot record', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);

    // A second submit, or a retried webhook, with the same key answers the same payment.
    $first = pay($this, [$kavya], '5000', more: ['key' => 'counter-7f3a']);
    $again = pay($this, [$kavya], '5000', more: ['key' => 'counter-7f3a']);
    expect($again->id)->toBe($first->id)->and(asChennaiAccountant($this, fn () => Payment::query()->count()))->toBe(1)
        ->and(moneyJournal($this))->toHaveCount(1);
    expect(fn () => pay($this, [$kavya], '6000', more: ['key' => 'counter-7f3a']))->toThrow(ValidationException::class);

    $refused = fn (string $amount, PaymentMode $mode = PaymentMode::Cash, array $more = []) => expect(fn () => pay($this, [$kavya], $amount, $mode, $more))->toThrow(ValidationException::class);
    $refused('0');
    $refused('100.005');
    $refused('ten');
    $refused('500', more: ['on' => CarbonImmutable::parse('2026-12-08')]);
    $refused('500', PaymentMode::Neft);
    $refused('500', PaymentMode::Cheque, ['reference' => null]);
    $refused('500', more: ['entity' => asChennaiAccountant($this, fn () => LegalEntity::query()->create(['name' => 'Sri Vidya Transport Services', 'kind' => LegalEntityKind::Company])->refresh())]);
    expect(asChennaiAccountant($this, fn () => Payment::query()->count()))->toBe(1);
});

it('refuses in the database any change to money received, and allocations that do not fit', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    $arun = admitTo($b, $this->sections['A'], 'Arun Kumar', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $payment = pay($this, [$kavya], '40000');

    asChennaiAccountant($this, function () use ($payment, $arun) {
        $allocation = PaymentAllocation::query()->firstOrFail();
        $entry = StudentAdvanceEntry::query()->firstOrFail();
        $arunDue = FeeDemand::query()->whereHas('enrollment', fn ($q) => $q->where('ulid', $arun))->firstOrFail();
        $refusals = [
            'payments' => fn () => DB::table('payments')->where('id', $payment->id)->update(['amount' => '1']),
            'payments delete' => fn () => DB::table('payments')->where('id', $payment->id)->delete(),
            'allocation' => fn () => DB::table('payment_allocations')->where('id', $allocation->id)->update(['amount' => '1']),
            'allocation delete' => fn () => DB::table('payment_allocations')->where('id', $allocation->id)->delete(),
            'advance' => fn () => DB::table('student_advance_entries')->where('id', $entry->id)->update(['amount' => '1']),
            // Another student's due, from this payment.
            'allocation_due' => fn () => DB::table('payment_allocations')->insert(['ulid' => (string) str()->ulid(), 'organization_id' => $payment->organization_id, 'school_id' => $payment->school_id,
                'payment_id' => $payment->id, 'fee_demand_id' => $arunDue->id, 'student_id' => $payment->student_id, 'amount' => '1', 'before_accrual' => false, 'created_at' => now()]),
            // A balance that does not follow the one before.
            'advance_balance' => fn () => DB::table('student_advance_entries')->insert(['ulid' => (string) str()->ulid(), 'organization_id' => $payment->organization_id, 'school_id' => $payment->school_id,
                'student_id' => $payment->student_id, 'legal_entity_id' => $payment->legal_entity_id, 'kind' => 'debit', 'amount' => '100', 'balance_after' => '3000', 'in_books' => true, 'created_at' => now()]),
            // More than the balance.
            'student_advance_entries_kind_check' => fn () => DB::table('student_advance_entries')->insert(['ulid' => (string) str()->ulid(), 'organization_id' => $payment->organization_id, 'school_id' => $payment->school_id,
                'student_id' => $payment->student_id, 'legal_entity_id' => $payment->legal_entity_id, 'kind' => 'debit', 'amount' => '4000.01', 'balance_after' => '-0.01', 'in_books' => true, 'created_at' => now()]),
            'payments_mode_check' => fn () => DB::table('payments')->insert(['ulid' => (string) str()->ulid(), 'organization_id' => $payment->organization_id, 'school_id' => $payment->school_id,
                'legal_entity_id' => $payment->legal_entity_id, 'student_id' => $payment->student_id, 'amount' => '10', 'mode' => 'neft', 'reference_no' => 'x', 'received_on' => '2026-12-07',
                'idempotency_key' => 'k', 'in_books' => false, 'created_at' => now()]),
        ];
        foreach ($refusals as $what => $attempt) {
            try {
                DB::transaction($attempt);
                $this->fail("{$what} was allowed");
            } catch (QueryException $e) {
                expect($e->getMessage())->toContain(str_contains($what, ' ') || in_array($what, ['payments', 'allocation', 'advance'], true) ? 'permission denied' : $what);
            }
        }
    });
});
