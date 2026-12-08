<?php

use App\Modules\Books\Models\JournalEntry;
use App\Modules\Books\Models\JournalLine;
use App\Modules\Fees\Models\Cheque;
use App\Modules\Fees\Models\Payment;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\SchoolSetup\Models\Section;
use App\Platform\Documents\Models\GeneratedDocument;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Messaging\ChannelDrivers;
use App\Platform\Messaging\Enums\Channel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\RecordingDriver;
use Tests\TestCase;

/*
| The cheque register (decision 122, Phase 4a M4 part C; document 10, Sections 5 and 9): a cheque
| or draft taken at the counter is in hand, perhaps post-dated; the Accountant deposits it into a
| bank account of its entity, then records it cleared (Cheques in Hand to the bank) or bounced
| (the payment taken back, the receipt cancelled, the bounce charge raised, the family told).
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

/** A cheque taken at Selvi's counter; answers the receipt. */
function chequePay(TestCase $t, string $student, string $amount, string $number = '004512', array $more = []): array
{
    return $t->cashier->post('/api/v1/fees/counter/payments', [
        'students' => [$student], 'entity' => $t->trust, 'amount' => $amount, 'mode' => 'cheque', 'reference' => $number,
        'cheque_bank' => 'Indian Bank', 'cheque_date' => '2026-12-07', 'key' => 'key-'.str()->random(12), ...$more,
    ])->assertCreated()->json('data');
}

/** The register as Priya sees it: `[cheques by number, meta]`. */
function register(TestCase $t, string $status = 'open'): array
{
    $answer = $t->browser->get("/api/v1/fees/cheques?status={$status}&from=2026-12-01&to=2026-12-31")->assertOk()->json();

    return [collect($answer['data'])->keyBy('number')->all(), $answer['meta']];
}

/** The trust's entries for payments and cheques: date, then each line as "code debit credit". */
function chequeJournal(TestCase $t): array
{
    return asChennaiAccountant($t, fn () => JournalEntry::query()->with(['lines' => fn ($q) => $q->orderBy('id'), 'lines.account'])
        ->whereIn('source_type', [(new Payment)->getMorphClass(), (new Cheque)->getMorphClass()])->orderBy('id')->get()
        ->map(fn (JournalEntry $e) => $e->entry_date->format('d/m/Y').' '.$e->lines->map(fn (JournalLine $l) => "{$l->account->code} {$l->debit} {$l->credit}")->implode(', '))->all());
}

function deposit(TestCase $t, array $cheques, string $date = '2026-12-07'): TestResponse
{
    [, $meta] = register($t);

    return $t->browser->post('/api/v1/fees/cheques/deposit', ['cheques' => $cheques, 'bank_account' => $meta['bank_accounts'][0]['id'], 'date' => $date]);
}

it('takes a cheque at the counter, deposits it and clears it into the bank', function () {
    $kavya = admitTo($this->browser, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $receipt = chequePay($this, studentOf($this, $kavya), '12000');

    [$cheques, $meta] = register($this);
    $cheque = $cheques['004512'];
    expect($cheque)->toMatchArray(['bank_name' => 'Indian Bank', 'cheque_date' => '2026-12-07', 'amount' => '12000.00', 'status' => 'received', 'collected_by' => 'Selvi Rajan'])
        ->and($cheque['receipt'])->toMatchArray(['number' => 'R/26-27/00001', 'status' => 'issued'])
        ->and($meta)->toMatchArray(['all' => true, 'manage' => true])
        ->and($meta['bank_accounts'][0]['label'])->toStartWith('State Bank of India');
    // The receipt says where the cheque is drawn, and that it is subject to realisation.
    asChennaiAccountant($this, fn () => expect(GeneratedDocument::query()->firstOrFail()->data_snapshot['receipt'])->toMatchArray(['cheque_bank' => 'Indian Bank', 'cheque_date' => '2026-12-07']));
    expect(paidOf($this, $kavya)[0])->toBe('Tuition Fee Quarter 1: 12000.00 / 0.00 paid');

    // Only a deposited cheque clears; it cannot clear before it went in, nor on a day not yet come.
    $this->browser->post("/api/v1/fees/cheques/{$cheque['id']}/clear", ['date' => '2026-12-07'])->assertStatus(422)->assertJsonValidationErrors('cheque');
    deposit($this, [$cheque['id']])->assertOk()->assertJsonPath('data.deposited', 1);
    expect(register($this)[0]['004512'])->toMatchArray(['status' => 'deposited', 'deposited_on' => '2026-12-07']);
    deposit($this, [$cheque['id']])->assertStatus(422)->assertJsonValidationErrors(['cheques' => 'Cheque 004512 is not in hand any more.']);
    $this->browser->post("/api/v1/fees/cheques/{$cheque['id']}/clear", ['date' => '2026-12-08'])->assertStatus(422)->assertJsonValidationErrors(['date' => 'The date cannot be after today.']);

    $this->browser->post("/api/v1/fees/cheques/{$cheque['id']}/clear", ['date' => '2026-12-07'])->assertOk()->assertJsonPath('data.status', 'cleared');

    // Cheques in Hand (1310) takes the money from the receivable, and gives it to the bank on clearing.
    $journal = chequeJournal($this);
    expect($journal)->toHaveCount(2)
        ->and($journal[0])->toBe('07/12/2026 1310 12000.00 0.00, 1410 0.00 12000.00')
        ->and($journal[1])->toMatch('/^07\/12\/2026 \d+ 12000\.00 0\.00, 1310 0\.00 12000\.00$/');
    expect(register($this)[0])->toBe([])
        ->and(register($this, 'cleared')[0]['004512']['cleared_on'])->toBe('2026-12-07');
    // A cleared cheque's receipt is not cancelled: the money is in the bank.
    $this->cashier->post("/api/v1/fees/receipts/{$receipt['id']}/cancellation", ['reason' => 'Wrong student chosen'])
        ->assertStatus(422)->assertJsonValidationErrors(['reason' => 'This cheque has cleared']);
});

it('takes back a bounced cheque, cancels its receipt, charges the bounce charge and tells the family', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $student = studentOf($this, $kavya);
    $b->post("/api/v1/guardians/students/{$student}", ['relation' => 'mother', 'is_fee_payer' => true,
        'new' => ['full_name' => 'S. Lakshmi', 'mobile' => '98400 99999', 'email' => 'lakshmi.s@example.in', 'language' => 'en']])->assertCreated();
    $b->put('/api/v1/fees/settings', ['allocation_order' => 'due_date', 'bounce_fee_head' => $this->setup['heads']['Cheque Bounce Charge'], 'bounce_charge' => '500'])
        ->assertOk()->assertJsonPath('data.bounce_charge', '500.00');
    $receipt = chequePay($this, $student, '40000');
    $cheque = register($this)[0]['004512']['id'];
    deposit($this, [$cheque])->assertOk();
    $email = new RecordingDriver(Channel::Email);
    app(ChannelDrivers::class)->use($email);

    $b->post("/api/v1/fees/cheques/{$cheque}/bounce", ['date' => '2026-12-07'])->assertStatus(422)->assertJsonValidationErrors('reason');
    $b->post("/api/v1/fees/cheques/{$cheque}/bounce", ['date' => '2026-12-07', 'reason' => 'Funds insufficient'])->assertOk()
        ->assertJsonPath('data.status', 'bounced')->assertJsonPath('data.bounce_charge', '500.00');

    expect(paidOf($this, $kavya))->toBe([
        'Tuition Fee Quarter 1: 0.00 / 12000.00 open',
        'Tuition Fee Quarter 2: 0.00 / 12000.00 open',
        'Tuition Fee Quarter 3: 0.00 / 12000.00 open',
        'Cheque Bounce Charge Cheque bounce charge (cheque 004512): 0.00 / 500.00 open',
        'Tuition Fee Quarter 4: 0.00 / 12000.00 open',
    ]);
    // The cheque's entry and its reversal; the bounce charge to Cheque Bounce Charges (4310).
    expect(chequeJournal($this))->toBe([
        '07/12/2026 1310 40000.00 0.00, 1410 0.00 36000.00, 2110 0.00 4000.00',
        '07/12/2026 1310 0.00 40000.00, 1410 36000.00 0.00, 2110 4000.00 0.00',
    ])->and(collect(feeJournal($this))->last())->toBe('07/12/2026 1410 500.00 0.00, 4310 0.00 500.00');
    $page = $b->get("/api/v1/fees/students/{$kavya}")->json('data');
    expect($page['payments'][0])->toMatchArray(['cancelled_on' => '2026-12-07', 'bounced' => true, 'cheque_status' => 'bounced'])
        ->and($page['payments'][0]['receipt']['status'])->toBe('cancelled');
    asChennaiAccountant($this, fn () => expect(GeneratedDocument::query()->firstOrFail())->toMatchArray(['status' => 'cancelled', 'cancel_reason' => 'Cheque 004512 bounced: Funds insufficient']));
    expect(register($this, 'bounced')[0]['004512'])->toMatchArray(['bounced_on' => '2026-12-07', 'bounce_reason' => 'Funds insufficient', 'bounce_charge' => '500.00']);

    expect($email->sent)->toHaveCount(1)
        ->and($email->sent[0]->to)->toBe('lakshmi.s@example.in')
        ->and($email->sent[0]->subject)->toBe('Cheque 004512 was returned unpaid')
        ->and($email->sent[0]->body)->toContain('returned unpaid by the bank on 07/12/2026 (Funds insufficient)')
        ->and($email->sent[0]->body)->toContain('Amount now due: ₹36,500.00');

    // Once only; the receipt cannot be sent or cancelled any more.
    $b->post("/api/v1/fees/cheques/{$cheque}/bounce", ['date' => '2026-12-07', 'reason' => 'Funds insufficient'])->assertStatus(422);
    $this->cashier->post("/api/v1/fees/receipts/{$receipt['id']}/cancellation", ['reason' => 'Wrong student chosen'])->assertStatus(422);
});

it('charges nothing for a bounce when the Accountant says so, or when no charge is set', function () {
    $kavya = admitTo($this->browser, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $student = studentOf($this, $kavya);
    chequePay($this, $student, '12000', '004512');
    chequePay($this, $student, '12000', '004513');
    [$cheques] = register($this);
    deposit($this, [$cheques['004512']['id'], $cheques['004513']['id']])->assertOk()->assertJsonPath('data.deposited', 2);

    // No charge set: a charge asked for is refused; none asked, none charged.
    $this->browser->post("/api/v1/fees/cheques/{$cheques['004512']['id']}/bounce", ['date' => '2026-12-07', 'reason' => 'Signature differs', 'charge' => '300'])
        ->assertStatus(422)->assertJsonValidationErrors('charge');
    $this->browser->post("/api/v1/fees/cheques/{$cheques['004512']['id']}/bounce", ['date' => '2026-12-07', 'reason' => 'Signature differs'])->assertOk()->assertJsonPath('data.bounce_charge', null);

    $this->browser->put('/api/v1/fees/settings', ['allocation_order' => 'due_date', 'bounce_fee_head' => $this->setup['heads']['Cheque Bounce Charge'], 'bounce_charge' => '500'])->assertOk();
    $this->browser->post("/api/v1/fees/cheques/{$cheques['004513']['id']}/bounce", ['date' => '2026-12-07', 'reason' => 'Account closed', 'charge' => '0'])->assertOk()->assertJsonPath('data.bounce_charge', null);
    expect(collect(paidOf($this, $kavya))->filter(fn ($l) => str_contains($l, 'Bounce'))->all())->toBe([]);
});

it('keeps post-dated and stale cheques to their dates, and returns a cheque whose receipt is cancelled in hand', function () {
    $kavya = admitTo($this->browser, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $student = studentOf($this, $kavya);

    // Up to 90 days ahead, and not stale; the bank is needed.
    $this->cashier->post('/api/v1/fees/counter/payments', ['students' => [$student], 'entity' => $this->trust, 'amount' => '1000', 'mode' => 'cheque', 'reference' => '1', 'key' => 'key-nobank-0001'])
        ->assertStatus(422)->assertJsonValidationErrors(['cheque_bank' => 'Enter the bank the cheque or draft is drawn on.']);
    foreach (['2027-03-08', '2026-09-06'] as $date) {
        $this->cashier->post('/api/v1/fees/counter/payments', ['students' => [$student], 'entity' => $this->trust, 'amount' => '1000', 'mode' => 'cheque', 'reference' => '1',
            'cheque_bank' => 'Indian Bank', 'cheque_date' => $date, 'key' => "key-{$date}"])->assertStatus(422)->assertJsonValidationErrors('cheque_date');
    }
    chequePay($this, $student, '12000', '004520', ['cheque_date' => '2026-12-20']);
    $draft = chequePay($this, $student, '12000', 'DD7781', ['mode' => 'dd', 'cheque_bank' => 'Canara Bank']);
    [$cheques] = register($this);
    expect($cheques['DD7781'])->toMatchArray(['mode' => 'dd', 'bank_name' => 'Canara Bank']);

    deposit($this, [$cheques['004520']['id']])->assertStatus(422)->assertJsonValidationErrors(['cheques' => 'Cheque 004520 is dated 20/12/2026; it can be deposited from that day.']);

    // A cancellation waiting holds the deposit; approved, the draft in hand is returned.
    $this->cashier->post("/api/v1/fees/receipts/{$draft['id']}/cancellation", ['reason' => 'Wrong student chosen'])->assertOk();
    deposit($this, [$cheques['DD7781']['id']])->assertStatus(422)->assertJsonValidationErrors(['cheques' => 'waits for approval']);
    $request = collect($this->browser->get('/api/v1/approvals?box=waiting')->json('data'))->firstWhere('workflow.key', 'fees.receipt_cancellation');
    $this->browser->post("/api/v1/approvals/{$request['id']}/approve")->assertOk();
    expect(register($this, 'returned')[0]['DD7781']['status'])->toBe('returned')
        ->and(array_keys(register($this)[0]))->toBe(['004520']);

    // Once deposited, a cheque's receipt waits for the bank instead.
    $this->travelTo(now()->setDate(2026, 12, 21)->setTime(10, 0));
    $this->browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $this->cashier = $this->signIn(self::HOST_CHENNAI, 'selvi@srividya.example');
    deposit($this, [$cheques['004520']['id']], '2026-12-21')->assertOk();
    $receipt = collect($this->browser->get('/api/v1/fees/receipts?from=2026-12-07&to=2026-12-07')->json('data'))->firstWhere('reference', '004520');
    $this->cashier->post("/api/v1/fees/receipts/{$receipt['id']}/cancellation", ['reason' => 'Wrong student chosen'])
        ->assertStatus(422)->assertJsonValidationErrors(['reason' => 'This cheque is in the bank']);
});

it('shows a cashier the cheques of their own sessions, and leaves the bank to the Accountant', function () {
    $kavya = admitTo($this->browser, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $student = studentOf($this, $kavya);
    chequePay($this, $student, '1000', '004512');
    $this->browser->post('/api/v1/fees/counter/session', ['opening_cash' => '0'])->assertCreated();
    $this->browser->post('/api/v1/fees/counter/payments', ['students' => [$student], 'entity' => $this->trust, 'amount' => '1000', 'mode' => 'cheque', 'reference' => '009900',
        'cheque_bank' => 'HDFC Bank', 'key' => 'key-priya-0001'])->assertCreated();

    $own = $this->cashier->get('/api/v1/fees/cheques')->assertOk();
    expect(collect($own->json('data'))->pluck('number')->all())->toBe(['004512'])
        ->and($own->json('meta'))->toMatchArray(['all' => false, 'manage' => false, 'bank_accounts' => [], 'bounce_charge' => null]);
    $id = $own->json('data.0.id');
    $this->cashier->post('/api/v1/fees/cheques/deposit', ['cheques' => [$id], 'bank_account' => $id, 'date' => '2026-12-07'])->assertForbidden();
    $this->cashier->post("/api/v1/fees/cheques/{$id}/bounce", ['date' => '2026-12-07', 'reason' => 'Funds insufficient'])->assertForbidden();
    expect(array_keys(register($this)[0]))->toBe(['004512', '009900']);
});

it('keeps the bounce charge on a fine or charge head', function () {
    $b = $this->browser;
    $b->put('/api/v1/fees/settings', ['allocation_order' => 'due_date', 'bounce_fee_head' => $this->setup['heads']['Tuition Fee'], 'bounce_charge' => '500'])
        ->assertStatus(422)->assertJsonValidationErrors('bounce_fee_head');
    $b->put('/api/v1/fees/settings', ['allocation_order' => 'due_date', 'bounce_fee_head' => $this->setup['heads']['Cheque Bounce Charge']])
        ->assertStatus(422)->assertJsonValidationErrors('bounce_charge');
    $b->put('/api/v1/fees/settings', ['allocation_order' => 'due_date', 'bounce_fee_head' => $this->setup['heads']['Cheque Bounce Charge'], 'bounce_charge' => '0'])
        ->assertStatus(422)->assertJsonValidationErrors('bounce_charge');
    $b->put('/api/v1/fees/settings', ['allocation_order' => 'due_date', 'bounce_fee_head' => $this->setup['heads']['Cheque Bounce Charge'], 'bounce_charge' => '750.50'])
        ->assertOk()->assertJsonPath('data.bounce_charge', '750.50');
    // Saving the order alone takes the charge away, as the screen sends both.
    $b->put('/api/v1/fees/settings', ['allocation_order' => 'priority'])->assertOk()->assertJsonPath('data.bounce_fee_head', null);
});

it('refuses in the database a cheque out of step', function () {
    $kavya = admitTo($this->browser, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $student = studentOf($this, $kavya);
    chequePay($this, $student, '1000', '004512');
    $this->cashier->post('/api/v1/fees/counter/payments', ['students' => [$student], 'entity' => $this->trust, 'amount' => '1000', 'mode' => 'cash', 'key' => 'key-cash-000001'])->assertCreated();

    asChennaiAccountant($this, function () {
        $cheque = Cheque::query()->firstOrFail();
        $cash = Payment::query()->where('mode', 'cash')->firstOrFail();
        $savepoint = fn (Closure $work) => DB::transaction($work);
        // Steps out of order, and changes to what was written.
        expect(fn () => $savepoint(fn () => Cheque::query()->whereKey($cheque->id)->update(['status' => 'cleared', 'cleared_on' => '2026-12-07', 'settled_by' => 1])))->toThrow(QueryException::class);
        expect(fn () => $savepoint(fn () => Cheque::query()->whereKey($cheque->id)->update(['bank_name' => 'Canara Bank'])))->toThrow(QueryException::class);
        expect(fn () => $savepoint(fn () => Cheque::query()->whereKey($cheque->id)->delete()))->toThrow(QueryException::class);
        // A cheque only for a payment by cheque or draft, starting in hand.
        expect(fn () => $savepoint(fn () => Cheque::query()->create(['payment_id' => $cash->id, 'cheque_date' => '2026-12-07', 'status' => 'received'])))->toThrow(QueryException::class);
        // Every payment by cheque is in the register by the end of its transaction.
        expect(fn () => $savepoint(function () use ($cash) {
            DB::statement('SET CONSTRAINTS payments_cheque_registered IMMEDIATE');
            $copy = $cash->replicate(['ulid']);
            $copy->fill(['mode' => 'cheque', 'reference_no' => '777777', 'idempotency_key' => 'key-copy-000001'])->save();
        }))->toThrow(QueryException::class);
    });
});
