<?php

use App\Modules\Fees\Demands\Demands;
use App\Modules\Fees\Models\PaymentAllocation;
use App\Modules\Fees\Models\Receipt;
use App\Modules\Fees\Payments\Advances;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\SchoolSetup\Models\Section;
use App\Platform\Documents\Models\GeneratedDocument;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Messaging\ChannelDrivers;
use App\Platform\Messaging\Enums\Channel;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Tests\Support\RecordingDriver;
use Tests\TestCase;

/*
| Cancelling a receipt and sending receipts (decision 121, Phase 4a M4 part B; document 10,
| Section 3.6): the cashier asks with a reason, the Accountant approves, and the payment is taken
| back: allocations reversed by new rows, the advance it left taken back, its journal entries
| reversed, the receipt and its document cancelled. The family hears of each payment by message.
*/

require_once __DIR__.'/FeesHelpers.php';

beforeEach(function () {
    $this->seedPeople();
    $this->travelTo(now()->setDate(2026, 12, 7)->setTime(10, 0));
    $this->giveRoles($this->priya, $this->chennai, ['accountant', 'school_admin']);
    $this->selvi = $this->makeUser('Selvi Rajan', email: 'selvi@srividya.example');
    $this->grant($this->selvi, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($this->selvi, $this->chennai, ['cashier']);
    $this->switchModule($this->chennai, 'fees');
    $this->browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $this->setup = structuresSetup($this, $this->browser);
    $this->sections = asChennaiAccountant($this, fn () => Section::query()->pluck('ulid', 'name')->all());
    $this->trust = asChennaiAccountant($this, fn () => LegalEntity::query()->where('name', 'Sri Vidya Educational Trust')->firstOrFail()->ulid);
    $this->cashier = $this->signIn(self::HOST_CHENNAI, 'selvi@srividya.example');
    $this->cashier->post('/api/v1/fees/counter/session', ['opening_cash' => '0'])->assertCreated();
});

afterEach(function () {
    if (isset($this->setup)) {
        expect(controlFindings($this))->toBe([]);
    }
});

/** Takes a payment at Selvi's counter; answers the receipt. */
function counterPay(TestCase $t, array $students, string $amount, array $more = []): array
{
    return $t->cashier->post('/api/v1/fees/counter/payments', [
        'students' => $students, 'entity' => $t->trust, 'amount' => $amount, 'mode' => 'cash', 'key' => 'key-'.str()->random(12), ...$more,
    ])->assertCreated()->json('data');
}

/** Selvi asks to cancel; Priya, the Accountant, approves or rejects. */
function cancelReceipt(TestCase $t, string $receipt, bool $approve = true): void
{
    $t->cashier->post("/api/v1/fees/receipts/{$receipt}/cancellation", ['reason' => 'Wrong student chosen'])->assertOk()
        ->assertJsonPath('data.cancellation.status', 'waiting');
    $request = collect($t->browser->get('/api/v1/approvals?box=waiting')->json('data'))->firstWhere('workflow.key', 'fees.receipt_cancellation')
        ?? collect($t->browser->get('/api/v1/approvals?box=waiting')->json('data'))->last();
    $t->browser->post("/api/v1/approvals/{$request['id']}/".($approve ? 'approve' : 'reject'), $approve ? [] : ['comment' => 'Paid correctly'])->assertOk();
}

it('takes the money back once the Accountant approves, and keeps every record', function () {
    $kavya = admitTo($this->browser, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $receipt = counterPay($this, [studentOf($this, $kavya)], '40000');
    expect(paidOf($this, $kavya)[2])->toBe('Tuition Fee Quarter 3: 12000.00 / 0.00 paid');

    cancelReceipt($this, $receipt['id']);

    expect(paidOf($this, $kavya))->toBe([
        'Tuition Fee Quarter 1: 0.00 / 12000.00 open',
        'Tuition Fee Quarter 2: 0.00 / 12000.00 open',
        'Tuition Fee Quarter 3: 0.00 / 12000.00 open',
        'Tuition Fee Quarter 4: 0.00 / 12000.00 open',
    ]);
    // The payment's entry and its reversal: cash 40,000 in and out, receivable 36,000 and advance 4,000 back.
    expect(moneyJournal($this))->toBe([
        '07/12/2026 1110 40000.00 0.00, 1410 0.00 36000.00, 2110 0.00 4000.00',
        '07/12/2026 1110 0.00 40000.00, 1410 36000.00 0.00, 2110 4000.00 0.00',
    ]);
    expect(receivable($this))->toBe('36000.00');

    $page = $this->browser->get("/api/v1/fees/students/{$kavya}")->json('data');
    expect($page['payments'][0])->toMatchArray(['cancelled_on' => '2026-12-07', 'receipt' => ['id' => $receipt['id'], 'number' => 'R/26-27/00001', 'status' => 'cancelled']])
        ->and($page['advances'][0]['balance'])->toBe('0.00')
        ->and($page['advances'][0]['entries'][0])->toMatchArray(['kind' => 'reversal', 'amount' => '4000.00'])
        ->and(collect(collect($page['demands'])->firstWhere('label', 'Quarter 1')['payments'])->pluck('from')->all())->toBe(['payment', 'cancelled']);

    expect($this->cashier->get('/api/v1/fees/counter')->json('data.session'))->toMatchArray(['collected' => '0.00', 'receipts' => 0]);
    expect($this->browser->get('/api/v1/fees/receipts')->json('data.0'))->toMatchArray(['status' => 'cancelled', 'cancellation' => ['status' => 'approved', 'reason' => 'Wrong student chosen']]);
    asChennaiAccountant($this, function () {
        expect(GeneratedDocument::query()->where('type_key', 'fees.receipt')->firstOrFail())->toMatchArray(['status' => 'cancelled', 'cancel_reason' => 'Wrong student chosen'])
            ->and(PaymentAllocation::query()->count())->toBe(6);
    });

    // Once only; the number is never used again.
    $this->cashier->post("/api/v1/fees/receipts/{$receipt['id']}/cancellation", ['reason' => 'Asked twice'])->assertStatus(422);
    expect(counterPay($this, [studentOf($this, $kavya)], '12000')['receipt_no'])->toBe('R/26-27/00002');
});

it('leaves the receipt as it was when the cancellation is rejected', function () {
    $kavya = admitTo($this->browser, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $receipt = counterPay($this, [studentOf($this, $kavya)], '12000');
    $this->cashier->post("/api/v1/fees/receipts/{$receipt['id']}/cancellation", ['reason' => 'x'])->assertStatus(422);

    cancelReceipt($this, $receipt['id'], approve: false);

    expect($this->browser->get('/api/v1/fees/receipts')->json('data.0'))->toMatchArray(['status' => 'issued', 'cancellation' => ['status' => 'rejected', 'reason' => 'Wrong student chosen']]);
    expect(paidOf($this, $kavya)[0])->toBe('Tuition Fee Quarter 1: 12000.00 / 0.00 paid');
    // Asked again after a rejection, it waits again.
    $this->cashier->post("/api/v1/fees/receipts/{$receipt['id']}/cancellation", ['reason' => 'Paid twice by mistake'])->assertOk();
});

it('reverses a family payment for each child', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    $nila = admitTo($b, $this->sections['B'], 'Nila Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    [$k, $n] = [studentOf($this, $kavya), studentOf($this, $nila)];
    $father = $b->post("/api/v1/guardians/students/{$k}", ['relation' => 'father', 'is_fee_payer' => true, 'new' => ['full_name' => 'R. Murugan', 'mobile' => '98400 12345', 'language' => 'ta']])
        ->assertCreated()->json('data.guardians.0.guardian.id');
    $b->post("/api/v1/guardians/students/{$n}", ['relation' => 'father', 'is_fee_payer' => true, 'guardian' => $father])->assertCreated();

    $receipt = counterPay($this, [$k, $n], '24000', ['payer' => $father]);
    expect(moneyJournal($this))->toHaveCount(2);
    cancelReceipt($this, $receipt['id']);

    expect(moneyJournal($this))->toHaveCount(4)->and(receivable($this))->toBe('72000.00');
    expect(paidOf($this, $kavya)[0])->toBe('Tuition Fee Quarter 1: 0.00 / 12000.00 open')
        ->and(paidOf($this, $nila)[0])->toBe('Tuition Fee Quarter 1: 0.00 / 12000.00 open');
});

it('refuses once the advance it left has been used, or a due it paid early has fallen due since', function () {
    $kavya = admitTo($this->browser, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $student = studentOf($this, $kavya);
    $withAdvance = counterPay($this, [$student], '40000');
    // Quarter 4 paid ahead, as the Accountant chose.
    $quarter4 = collect($this->browser->get("/api/v1/fees/counter/families/{$student}")->json('data.entities.0.dues'))->firstWhere('label', 'Quarter 4')['id'];
    $this->browser->post('/api/v1/fees/counter/session', ['opening_cash' => '0'])->assertCreated();
    $early = $this->browser->post('/api/v1/fees/counter/payments', ['students' => [$student], 'entity' => $this->trust, 'amount' => '8000', 'mode' => 'cash',
        'allocate' => [['due' => $quarter4, 'amount' => '8000']], 'key' => 'key-early-0001'])->assertCreated()->json('data');

    // Quarter 4 falls due and accrues on 10 January; the advance pays the rest of it.
    $this->travelTo(CarbonImmutable::parse('2027-01-10 22:00', 'Asia/Kolkata'));
    asNightlyRun($this, function () {
        app(Demands::class)->accrueDue();
        app(Advances::class)->applyDue();
    });
    $this->cashier = $this->signIn(self::HOST_CHENNAI, 'selvi@srividya.example');
    $this->browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $this->cashier->post("/api/v1/fees/receipts/{$withAdvance['id']}/cancellation", ['reason' => 'Wrong student chosen'])
        ->assertStatus(422)->assertJsonValidationErrors(['reason' => 'The ₹4,000.00 this payment left as advance has since been used for dues']);
    $this->browser->post("/api/v1/fees/receipts/{$early['id']}/cancellation", ['reason' => 'Wrong student chosen'])
        ->assertStatus(422)->assertJsonValidationErrors(['reason' => 'they have fallen due since']);
});

it('lets a cashier ask only about the receipts of their own sessions', function () {
    $kavya = admitTo($this->browser, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $this->browser->post('/api/v1/fees/counter/session', ['opening_cash' => '0'])->assertCreated();
    $theirs = $this->browser->post('/api/v1/fees/counter/payments', ['students' => [studentOf($this, $kavya)], 'entity' => $this->trust, 'amount' => '1000', 'mode' => 'cash', 'key' => 'key-priya-0001'])
        ->assertCreated()->json('data.id');

    $this->cashier->post("/api/v1/fees/receipts/{$theirs}/cancellation", ['reason' => 'Wrong student chosen'])->assertNotFound();
});

it('tells the guardian who paid, and sends again on request', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $email = new RecordingDriver(Channel::Email);
    app(ChannelDrivers::class)->use($email);
    $student = studentOf($this, $kavya);

    // Nobody to tell yet: the payment is taken all the same.
    $first = counterPay($this, [$student], '1000');
    expect($email->sent)->toBe([]);
    $this->cashier->post("/api/v1/fees/receipts/{$first['id']}/send")->assertStatus(422)->assertJsonValidationErrors('receipt');

    $b->post("/api/v1/guardians/students/{$student}", ['relation' => 'mother', 'is_fee_payer' => true,
        'new' => ['full_name' => 'S. Lakshmi', 'mobile' => '98400 99999', 'email' => 'lakshmi.s@example.in', 'language' => 'en']])->assertCreated();
    $receipt = counterPay($this, [$student], '2000');

    expect($email->sent)->toHaveCount(1)
        ->and($email->sent[0]->to)->toBe('lakshmi.s@example.in')
        ->and($email->sent[0]->subject)->toBe('Fee receipt R/26-27/00002')
        ->and($email->sent[0]->body)->toContain('Sri Vidya Educational Trust has received ₹2,000.00 on 07/12/2026 towards the fees of Kavya Murugan')
        ->and($email->sent[0]->body)->toContain('/verify/');

    $this->cashier->post("/api/v1/fees/receipts/{$receipt['id']}/send")->assertOk()->assertJsonPath('data.sent_to', 1);
});

it('refuses in the database a reversal that does not mirror its allocation', function () {
    $kavya = admitTo($this->browser, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    counterPay($this, [studentOf($this, $kavya)], '12000');

    asChennaiAccountant($this, function () {
        $a = PaymentAllocation::query()->firstOrFail();
        $row = ['payment_id' => $a->payment_id, 'fee_demand_id' => $a->fee_demand_id, 'student_id' => $a->student_id, 'before_accrual' => $a->before_accrual];
        expect(fn () => PaymentAllocation::query()->create([...$row, 'amount' => '-100.00', 'reverses_allocation_id' => $a->id]))->toThrow(QueryException::class);
        expect(fn () => PaymentAllocation::query()->create([...$row, 'amount' => '-12000.00']))->toThrow(QueryException::class);
        expect(fn () => Receipt::query()->update(['status' => 'cancelled']))->not->toThrow(QueryException::class);
        expect(fn () => Receipt::query()->update(['status' => 'issued']))->toThrow(QueryException::class);
    });
});
