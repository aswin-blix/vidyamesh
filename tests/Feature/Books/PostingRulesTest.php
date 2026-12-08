<?php

use App\Modules\Books\Actions\SaveAccount;
use App\Modules\Books\Actions\SetUpBooks;
use App\Modules\Books\Contracts\Posting\AdvanceApplied;
use App\Modules\Books\Contracts\Posting\Allocation;
use App\Modules\Books\Contracts\Posting\CashDeposited;
use App\Modules\Books\Contracts\Posting\ChequeCleared;
use App\Modules\Books\Contracts\Posting\FeeLine;
use App\Modules\Books\Contracts\Posting\FeesAccrued;
use App\Modules\Books\Contracts\Posting\FeesReduced;
use App\Modules\Books\Contracts\Posting\GatewaySettled;
use App\Modules\Books\Contracts\Posting\PaidInto;
use App\Modules\Books\Contracts\Posting\PaymentReceived;
use App\Modules\Books\Contracts\Posting\ReductionKind;
use App\Modules\Books\Contracts\Posting\RefundApproved;
use App\Modules\Books\Contracts\Posting\RefundPaid;
use App\Modules\Books\Contracts\Postings;
use App\Modules\Books\Models\Account;
use App\Modules\Books\Models\AccountMapping;
use App\Modules\Books\Models\JournalEntry;
use App\Modules\Books\Models\JournalLine;
use App\Modules\Books\Posting\SourceRef;
use App\Modules\SchoolSetup\Enums\AccountingBasis;
use App\Modules\SchoolSetup\Enums\BankAccountType;
use App\Modules\SchoolSetup\Enums\LegalEntityKind;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/*
| The posting rules (decision 115; document 10, Section 5), on accrual and on cash basis, tested
| with document 10's worked examples posted through the real journal: each entry, each balance
| that must come to zero, and the trial balance.
*/

beforeEach(function () {
    $this->seedPeople();
    $this->travelTo(now()->setDate(2027, 11, 20)->setTime(10, 0));
    $this->books = [];
    foreach (['accrual' => AccountingBasis::Accrual, 'cash' => AccountingBasis::Cash] as $key => $basis) {
        $this->books[$key] = postingsAsPriya($this, function () use ($key, $basis) {
            $entity = LegalEntity::query()->create(['name' => $key === 'accrual' ? 'Sri Vidya Educational Trust' : 'Sri Vidya Transport Society',
                'kind' => LegalEntityKind::Trust, 'accounting_basis' => $basis, 'books_start_on' => '2027-04-01'])->refresh();
            $bank = new BankAccount(['legal_entity_id' => $entity->id, 'bank_name' => 'State Bank of India', 'branch' => 'T. Nagar', 'ifsc' => 'SBIN0001234', 'account_type' => BankAccountType::Current]);
            $bank->setNumber($key === 'accrual' ? '30214567890' : '30214567891');
            $bank->save();
            app(SetUpBooks::class)->run($entity);
            // A gateway account's clearing account, as online collection (M5) will add it.
            $group = Account::query()->where('legal_entity_id', $entity->id)->where('code', '1320')->firstOrFail();
            $razorpay = app(SaveAccount::class)->create($entity, ['code' => '1321', 'name' => 'Razorpay Clearing', 'parent' => $group->ulid]);
            AccountMapping::query()->create(['legal_entity_id' => $entity->id, 'system_key' => 'gateway_clearing:7', 'account_id' => $razorpay->id]);

            return ['entity' => $entity, 'bank' => $bank->id];
        });
    }
});

function postingsAsPriya(TestCase $t, Closure $work): mixed
{
    return (fn () => app(Tenancy::class)->run(TenantContext::school($this->chennai->organization_id, $this->chennai->id, userId: $this->priya->id), $work))->call($t);
}

/** The entity's account with this code. */
function acct(LegalEntity $entity, string $code): Account
{
    return Account::query()->where('legal_entity_id', $entity->id)->where('code', $code)->firstOrFail();
}

function record(TestCase $t, object $event): ?JournalEntry
{
    return postingsAsPriya($t, fn () => app(Postings::class)->record($event));
}

/** The entity's journal: each entry's date and its lines as "code debit credit". */
function journalOf(TestCase $t, LegalEntity $entity): array
{
    return postingsAsPriya($t, fn () => JournalEntry::query()->with(['lines' => fn ($q) => $q->orderBy('id'), 'lines.account'])->where('legal_entity_id', $entity->id)->orderBy('id')->get()
        ->map(fn (JournalEntry $e) => [$e->entry_date->format('d/m'), $e->lines->map(fn (JournalLine $l) => "{$l->account->code} {$l->debit} {$l->credit}")->all()])->all());
}

/** An account's balance (debits less credits), for one party when given. */
function balanceOf(TestCase $t, LegalEntity $entity, string $code, ?SourceRef $party = null): string
{
    return postingsAsPriya($t, function () use ($entity, $code, $party) {
        $lines = JournalLine::query()->where('account_id', acct($entity, $code)->id)
            ->when($party !== null, fn ($q) => $q->where('party_type', $party->getMorphClass())->where('party_id', $party->getKey()))->get();

        return (string) $lines->reduce(fn (BigDecimal $sum, JournalLine $l) => $sum->plus($l->debit)->minus($l->credit), BigDecimal::zero())->toScale(2);
    });
}

/** Total debits and total credits of the entity's journal. */
function trialTotals(TestCase $t, LegalEntity $entity): array
{
    return postingsAsPriya($t, function () use ($entity) {
        $lines = JournalLine::query()->whereIn('journal_entry_id', JournalEntry::query()->where('legal_entity_id', $entity->id)->select('id'))->get();

        return [(string) $lines->reduce(fn ($s, $l) => $s->plus($l->debit), BigDecimal::zero())->toScale(2), (string) $lines->reduce(fn ($s, $l) => $s->plus($l->credit), BigDecimal::zero())->toScale(2)];
    });
}

function day(string $date): CarbonImmutable
{
    return CarbonImmutable::parse($date);
}

it('posts worked example 1, a normal quarter, on accrual and on cash basis', function () {
    $ananya = new SourceRef('student', 1);
    foreach ($this->books as $basis => ['entity' => $entity, 'bank' => $bank]) {
        [$tuition, $transport] = postingsAsPriya($this, fn () => [acct($entity, '4110'), acct($entity, '4130')]);
        $q1 = new SourceRef('fee_demands.q1', 1);
        record($this, new FeesAccrued($entity, day('2027-04-01'), $q1, 'Quarter 1 fees, Ananya Iyer, Class 6 B', $ananya, [new FeeLine($tuition, '12000.00'), new FeeLine($transport, '4500.00')]));
        record($this, new FeesReduced($entity, day('2027-04-01'), new SourceRef('demand_adjustments', 1), 'Sibling concession, Tuition Q1', $ananya, ReductionKind::Concession, '1200.00'));
        record($this, new PaymentReceived($entity, day('2027-04-05'), new SourceRef('payments', 1), 'Receipt R/27-28/000123', $ananya, PaidInto::cash(), [new Allocation($tuition, '10000.00')]));
        record($this, new FeesAccrued($entity, day('2027-04-30'), new SourceRef('fee_demands', 9), 'Late fee, Tuition Q1, 20 days', $ananya, [new FeeLine('late_fees', '200.00')]));
        record($this, new PaymentReceived($entity, day('2027-04-30'), new SourceRef('payments', 2), 'Online payment', $ananya, PaidInto::gateway(7),
            [new Allocation($tuition, '800.00'), new Allocation($transport, '4500.00'), new Allocation('late_fees', '200.00')]));
        record($this, new GatewaySettled($entity, day('2027-05-02'), new SourceRef('gateway_settlements', 1), 'Razorpay settlement', 7, $bank, '5500.00', '110.00', '19.80'));

        $bankCode = postingsAsPriya($this, fn () => AccountMapping::query()->with('account')->where('legal_entity_id', $entity->id)->where('system_key', "bank:{$bank}")->firstOrFail()->account->code);
        $settled = ['02/05', ["{$bankCode} 5370.20 0.00", '5510 129.80 0.00', '1321 0.00 5500.00']];
        if ($basis === 'accrual') {
            expect(journalOf($this, $entity))->toBe([
                ['01/04', ['1410 16500.00 0.00', '4110 0.00 12000.00', '4130 0.00 4500.00']],
                ['01/04', ['4910 1200.00 0.00', '1410 0.00 1200.00']],
                ['05/04', ['1110 10000.00 0.00', '1410 0.00 10000.00']],
                ['30/04', ['1410 200.00 0.00', '4210 0.00 200.00']],
                ['30/04', ['1321 5500.00 0.00', '1410 0.00 5500.00']],
                $settled,
            ]);
            // Fees Receivable for Ananya comes to zero, as her ledger does; so does Gateway Clearing.
            expect(balanceOf($this, $entity, '1410', $ananya))->toBe('0.00')->and(trialTotals($this, $entity))->toBe(['38900.00', '38900.00']);
        } else {
            expect(journalOf($this, $entity))->toBe([
                ['05/04', ['1110 10000.00 0.00', '4110 0.00 10000.00']],
                ['30/04', ['1321 5500.00 0.00', '4110 0.00 800.00', '4130 0.00 4500.00', '4210 0.00 200.00']],
                $settled,
            ]);
            // Tuition income is ₹10,800 either way: ₹12,000 less ₹1,200 concession on accrual.
            expect(balanceOf($this, $entity, '4110'))->toBe('-10800.00')->and(trialTotals($this, $entity))->toBe(['21000.00', '21000.00']);
        }
        expect(balanceOf($this, $entity, '1321'))->toBe('0.00');
    }
    expect(balanceOf($this, $this->books['accrual']['entity'], '4110'))->toBe('-12000.00')
        ->and(balanceOf($this, $this->books['accrual']['entity'], '4910'))->toBe('1200.00');
});

it('posts worked example 2: a cheque with an overpayment, its bounce and the bounce charge; and an advance applied', function () {
    $farhan = new SourceRef('student', 2);
    foreach ($this->books as $basis => ['entity' => $entity, 'bank' => $bank]) {
        [$tuition, $admission, $caution] = postingsAsPriya($this, fn () => [acct($entity, '4110'), acct($entity, '4120'), acct($entity, '2130')]);
        record($this, new FeesAccrued($entity, day('2027-08-16'), new SourceRef('fee_demands.joining', 2), 'Fees on joining, Mohammed Farhan, Class 8', $farhan,
            [new FeeLine($tuition, '8000.00'), new FeeLine($admission, '15000.00'), new FeeLine($caution, '5000.00')]));
        $cheque = new PaymentReceived($entity, day('2027-08-16'), new SourceRef('payments', 3), 'Cheque 004512', $farhan, PaidInto::cheque(),
            [new Allocation($tuition, '8000.00'), new Allocation($admission, '15000.00'), new Allocation($caution, '5000.00')], '2000.00');
        record($this, $cheque);
        // 20 August: it bounces. The receipt is reversed, and a ₹500 charge raised.
        $reversal = postingsAsPriya($this, fn () => app(Postings::class)->reverse($cheque, day('2027-08-20'), 'Cheque 004512 bounced'));
        record($this, new FeesAccrued($entity, day('2027-08-20'), new SourceRef('fee_demands', 30), 'Cheque bounce charge', $farhan, [new FeeLine('bounce_charges', '500.00')]));

        $journal = journalOf($this, $entity);
        if ($basis === 'accrual') {
            expect($journal)->toBe([
                ['16/08', ['1410 28000.00 0.00', '4110 0.00 8000.00', '4120 0.00 15000.00', '2130 0.00 5000.00']],
                ['16/08', ['1310 30000.00 0.00', '1410 0.00 28000.00', '2110 0.00 2000.00']],
                ['20/08', ['1310 0.00 30000.00', '1410 28000.00 0.00', '2110 2000.00 0.00']],
                ['20/08', ['1410 500.00 0.00', '4310 0.00 500.00']],
            ]);
            // He owes ₹28,500, as his ledger shows; no advance and no cheque left.
            expect(balanceOf($this, $entity, '1410', $farhan))->toBe('28500.00');
        } else {
            expect($journal)->toBe([
                ['16/08', ['1310 30000.00 0.00', '4110 0.00 8000.00', '4120 0.00 15000.00', '2130 0.00 5000.00', '2110 0.00 2000.00']],
                ['20/08', ['1310 0.00 30000.00', '4110 8000.00 0.00', '4120 15000.00 0.00', '2130 5000.00 0.00', '2110 2000.00 0.00']],
            ]);
        }
        expect($reversal->event_key)->toBe('fees.payment_received.reversed')
            ->and(balanceOf($this, $entity, '2110', $farhan))->toBe('0.00')->and(balanceOf($this, $entity, '1310'))->toBe('0.00');
        [$debits, $credits] = trialTotals($this, $entity);
        expect($debits)->toBe($credits);

        // Had it cleared: the bank has it, and on 10 October the ₹2,000 advance goes to Quarter 3.
        $cleared = new SourceRef('payments', 4);
        record($this, new PaymentReceived($entity, day('2027-08-16'), $cleared, 'Cheque 004513', $farhan, PaidInto::cheque(), [new Allocation($tuition, '8000.00')], '2000.00'));
        record($this, new ChequeCleared($entity, day('2027-08-18'), $cleared, 'Cheque 004513 cleared', $bank, '10000.00'));
        record($this, new FeesAccrued($entity, day('2027-10-01'), new SourceRef('fee_demands.q3', 2), 'Quarter 3 tuition', $farhan, [new FeeLine($tuition, '12000.00')]));
        $applied = record($this, new AdvanceApplied($entity, day('2027-10-10'), new SourceRef('fee_demands.q3', 2), 'Advance applied to Quarter 3', $farhan, [new Allocation($tuition, '2000.00')]));
        expect(collect(journalOf($this, $entity))->last()[1])->toBe($basis === 'accrual' ? ['2110 2000.00 0.00', '1410 0.00 2000.00'] : ['2110 2000.00 0.00', '4110 0.00 2000.00'])
            ->and($applied->voucher_type->value)->toBe('journal')
            ->and(balanceOf($this, $entity, '2110', $farhan))->toBe('0.00')->and(balanceOf($this, $entity, '1310'))->toBe('0.00');
    }
});

it('posts worked example 3: a deposit refunded less a library fine', function () {
    $priya = new SourceRef('student', 3);
    foreach ($this->books as $basis => ['entity' => $entity, 'bank' => $bank]) {
        $caution = postingsAsPriya($this, fn () => acct($entity, '2130'));
        record($this, new FeesAccrued($entity, day('2027-06-10'), new SourceRef('fee_demands', 39), 'Caution deposit', $priya, [new FeeLine($caution, '5000.00')]));
        record($this, new PaymentReceived($entity, day('2027-06-10'), new SourceRef('payments', 5), 'Caution deposit', $priya, PaidInto::bank($bank), [new Allocation($caution, '5000.00')]));
        record($this, new FeesAccrued($entity, day('2027-11-01'), new SourceRef('fee_demands', 40), 'Library fine', $priya, [new FeeLine('late_fees', '350.00')]));
        $refund = new SourceRef('refunds', 1);
        record($this, new RefundApproved($entity, day('2027-11-15'), $refund, 'Deposit refund on withdrawal', $priya, [new FeeLine($caution, '5000.00')], [new Allocation('late_fees', '350.00')]));
        record($this, new RefundPaid($entity, day('2027-11-16'), $refund, 'Deposit refund paid', $priya, PaidInto::bank($bank), [new FeeLine($caution, '4650.00')]));

        $bankCode = postingsAsPriya($this, fn () => AccountMapping::query()->with('account')->where('legal_entity_id', $entity->id)->where('system_key', "bank:{$bank}")->firstOrFail()->account->code);
        $tail = array_slice(journalOf($this, $entity), $basis === 'accrual' ? 3 : 1);
        expect($tail)->toBe($basis === 'accrual'
            ? [['15/11', ['2130 5000.00 0.00', '1410 0.00 350.00', '2140 0.00 4650.00']], ['16/11', ['2140 4650.00 0.00', "{$bankCode} 0.00 4650.00"]]]
            : [['15/11', ['2130 350.00 0.00', '4210 0.00 350.00']], ['16/11', ['2130 4650.00 0.00', "{$bankCode} 0.00 4650.00"]]]);
        // Her deposit and her ledger come to zero; nothing is left payable.
        expect(balanceOf($this, $entity, '2130', $priya))->toBe('0.00')->and(balanceOf($this, $entity, '1410', $priya))->toBe('0.00')
            ->and(balanceOf($this, $entity, '2140'))->toBe('0.00');
    }
});

it('holds money paid ahead as Fees Received in Advance until the demand accrues; deposits cash; writes off; posts a write-off nothing on cash basis', function () {
    $kavya = new SourceRef('student', 4);
    ['entity' => $entity, 'bank' => $bank] = $this->books['accrual'];
    $tuition = postingsAsPriya($this, fn () => acct($entity, '4110'));
    record($this, new PaymentReceived($entity, day('2027-06-20'), new SourceRef('payments', 6), 'Quarter 2 paid early', $kavya, PaidInto::cash(), [new Allocation($tuition, '5000.00', accrued: false)]));
    record($this, new FeesAccrued($entity, day('2027-07-01'), new SourceRef('fee_demands.q2', 4), 'Quarter 2 tuition', $kavya, [new FeeLine($tuition, '12000.00', prepaid: '5000.00')], occasion: '2027-07-01'));
    record($this, new CashDeposited($entity, day('2027-06-20'), new SourceRef('cashier_sessions', 1), 'Day-end deposit', $bank, '5000.00'));
    record($this, new FeesReduced($entity, day('2027-11-20'), new SourceRef('demand_adjustments', 2), 'Written off', $kavya, ReductionKind::WriteOff, '7000.00'));

    expect(array_map(fn ($e) => $e[1], journalOf($this, $entity)))->toBe([
        ['1110 5000.00 0.00', '2120 0.00 5000.00'],
        ['1410 7000.00 0.00', '2120 5000.00 0.00', '4110 0.00 12000.00'],
        [postingsAsPriya($this, fn () => AccountMapping::query()->with('account')->where('system_key', "bank:{$bank}")->firstOrFail()->account->code).' 5000.00 0.00', '1110 0.00 5000.00'],
        ['5910 7000.00 0.00', '1410 0.00 7000.00'],
    ]);
    expect(balanceOf($this, $entity, '2120'))->toBe('0.00')->and(balanceOf($this, $entity, '1410', $kavya))->toBe('0.00')->and(balanceOf($this, $entity, '1110'))->toBe('0.00');

    // Cash basis: demands, concessions and write-offs post nothing, and so have nothing to reverse.
    $cash = $this->books['cash']['entity'];
    $accrued = new FeesAccrued($cash, day('2027-07-01'), new SourceRef('fee_demands.q2', 4), 'Quarter 2 tuition', $kavya, [new FeeLine(postingsAsPriya($this, fn () => acct($cash, '4110')), '12000.00')]);
    expect(record($this, $accrued))->toBeNull()
        ->and(record($this, new FeesReduced($cash, day('2027-07-01'), new SourceRef('demand_adjustments', 3), 'Concession', $kavya, ReductionKind::Concession, '1200.00')))->toBeNull()
        ->and(postingsAsPriya($this, fn () => app(Postings::class)->reverse($accrued, day('2027-07-02'), 'Undo')))->toBeNull()
        ->and(journalOf($this, $cash))->toBe([]);
});

it('posts an event once, reverses it once, and refuses what it cannot post', function () {
    $kavya = new SourceRef('student', 4);
    ['entity' => $entity] = $this->books['accrual'];
    $payment = new PaymentReceived($entity, day('2027-11-14'), new SourceRef('payments', 7), 'Term 2 fees', $kavya, PaidInto::cash(), [new Allocation('late_fees', '100.00')]);
    $first = record($this, $payment);
    expect(record($this, $payment)->id)->toBe($first->id)->and($first->voucher_type->value)->toBe('receipt')->and($first->narration)->toBe('Term 2 fees');
    $lines = postingsAsPriya($this, fn () => $first->lines()->orderBy('id')->get());
    // The cash side names no one; the student's balance does.
    expect($lines->pluck('party_id')->all())->toBe([null, 4])->and($lines[1]->party_type)->toBe('student');
    $reversal = postingsAsPriya($this, fn () => app(Postings::class)->reverse($payment, day('2027-11-15'), 'Entered twice'));
    expect(postingsAsPriya($this, fn () => app(Postings::class)->reverse($payment, day('2027-11-16'), 'Again'))->id)->toBe($reversal->id);

    // Two accruals on one record are told apart by their occasion.
    $q = new SourceRef('student_enrollments', 4);
    $july = record($this, new FeesAccrued($entity, day('2027-07-01'), $q, 'Q2', $kavya, [new FeeLine('late_fees', '10.00')], occasion: '2027-07-01'));
    $october = record($this, new FeesAccrued($entity, day('2027-10-01'), $q, 'Q3', $kavya, [new FeeLine('late_fees', '10.00')], occasion: '2027-10-01'));
    expect($july->id)->not->toBe($october->id)->and($october->event_key)->toBe('fees.accrued:2027-10-01');

    // An unknown gateway, a day before the books, a settlement that charges more than it collected.
    expect(fn () => record($this, new GatewaySettled($entity, day('2027-11-14'), new SourceRef('gateway_settlements', 2), 'x', 99, $this->books['accrual']['bank'], '100.00', '1.00', '0.18')))
        ->toThrow(ValidationException::class);
    expect(fn () => record($this, new PaymentReceived($entity, day('2027-03-31'), new SourceRef('payments', 8), 'x', $kavya, PaidInto::cash(), [new Allocation('late_fees', '1.00')])))
        ->toThrow(ValidationException::class);
    expect(fn () => record($this, new GatewaySettled($entity, day('2027-11-14'), new SourceRef('gateway_settlements', 3), 'x', 7, $this->books['accrual']['bank'], '100.00', '100.00', '18.00')))
        ->toThrow(LogicException::class);
    expect(fn () => record($this, new RefundApproved($entity, day('2027-11-14'), new SourceRef('refunds', 2), 'x', $kavya, [new FeeLine('advance_from_students', '100.00')], [new Allocation('late_fees', '150.00')])))
        ->toThrow(LogicException::class);

    // An entity whose basis is not chosen posts nothing.
    $none = postingsAsPriya($this, fn () => LegalEntity::query()->create(['name' => 'Sri Vidya Sports Club', 'kind' => LegalEntityKind::Society])->refresh());
    expect(fn () => record($this, new CashDeposited($none, day('2027-11-14'), new SourceRef('cashier_sessions', 2), 'x', 1, '10.00')))->toThrow(ValidationException::class);
});
