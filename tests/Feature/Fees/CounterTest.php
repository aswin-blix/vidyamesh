<?php

use App\Modules\Fees\Enums\PaymentMode;
use App\Modules\Fees\Models\CashierSession;
use App\Modules\Fees\Models\Payment;
use App\Modules\Fees\Models\Receipt;
use App\Modules\Fees\Payments\PaymentRequest;
use App\Modules\Fees\Payments\Payments;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\Students\Models\StudentEnrollment;
use App\Platform\Documents\Models\GeneratedDocument;
use App\Platform\Documents\Rendering\Gotenberg;
use App\Platform\Identity\Enums\MemberType;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Tests\Support\RecordingGotenberg;
use Tests\TestCase;

/*
| The fee counter and its receipts (decision 120, Phase 4a M4 part A; document 10, Section 10): a
| person opens a session with the cash in the drawer, every payment they take belongs to it, and
| its receipt is numbered from the entity's series for the financial year in the same transaction.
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
});

afterEach(function () {
    if (isset($this->setup)) {
        expect(controlFindings($this))->toBe([]);
    }
});

/** The student's ID for an enrollment. */
function studentOf(TestCase $t, string $enrollment): string
{
    return asChennaiAccountant($t, fn () => StudentEnrollment::query()->where('ulid', $enrollment)->firstOrFail()->student->ulid);
}

it('opens one session at a time and takes payments in it, each with the next receipt number of the year', function () {
    $kavya = admitTo($this->browser, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $student = studentOf($this, $kavya);
    $cashier = $this->signIn(self::HOST_CHENNAI, 'selvi@srividya.example');
    $body = fn (string $amount, string $key) => ['students' => [$student], 'entity' => $this->trust, 'amount' => $amount, 'mode' => 'cash', 'key' => $key];

    // No session, no payment.
    $cashier->get('/api/v1/fees/counter')->assertOk()->assertJsonPath('data.session', null)->assertJsonPath('data.can_choose_dues', false);
    $cashier->post('/api/v1/fees/counter/payments', $body('12000', 'key-0000000001'))->assertStatus(422)->assertJsonValidationErrors('session');

    $cashier->post('/api/v1/fees/counter/session', ['opening_cash' => '2,000'])->assertStatus(422)->assertJsonValidationErrors('opening_cash');
    $cashier->post('/api/v1/fees/counter/session', ['opening_cash' => '2000'])->assertCreated()->assertJsonPath('data.session.opening_cash', '2000.00');
    $cashier->post('/api/v1/fees/counter/session', ['opening_cash' => '0'])->assertStatus(422)->assertJsonValidationErrors('session');

    $first = $cashier->post('/api/v1/fees/counter/payments', $body('12000', 'key-0000000001'))->assertCreated()->json('data');
    expect($first)->toMatchArray(['receipt_no' => 'R/26-27/00001', 'financial_year' => '2026-27', 'amount' => '12000.00', 'mode' => 'cash', 'status' => 'issued', 'students' => ['Kavya Murugan']]);

    // The same key again (a double click, a retry after a lost answer) answers the same receipt.
    expect($cashier->post('/api/v1/fees/counter/payments', $body('12000', 'key-0000000001'))->assertCreated()->json('data.id'))->toBe($first['id']);
    expect($cashier->post('/api/v1/fees/counter/payments', $body('500', 'key-0000000002'))->assertCreated()->json('data.receipt_no'))->toBe('R/26-27/00002');

    $session = $cashier->get('/api/v1/fees/counter')->json('data.session');
    expect($session)->toMatchArray(['collected' => '12500.00', 'receipts' => 2, 'by_mode' => ['cash' => '12500.00']]);

    // Each receipt is a document of its own, kept as a snapshot with a verification code.
    asChennaiAccountant($this, function () {
        expect(Receipt::query()->count())->toBe(2)
            ->and(Payment::query()->whereNull('cashier_session_id')->count())->toBe(0)
            ->and(GeneratedDocument::query()->where('type_key', 'fees.receipt')->pluck('document_no')->sort()->values()->all())->toBe(['R/26-27/00001', 'R/26-27/00002']);
    });

    // The student's page shows the receipt number against each payment.
    expect(collect($this->browser->get("/api/v1/fees/students/{$kavya}")->json('data.payments'))->pluck('receipt.number')->sort()->values()->all())
        ->toBe(['R/26-27/00001', 'R/26-27/00002']);
});

it('starts the series again in April and keeps one series for each entity', function () {
    $kavya = admitTo($this->browser, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $student = studentOf($this, $kavya);
    $this->browser->post('/api/v1/fees/counter/session', ['opening_cash' => '0'])->assertCreated();
    $pay = fn (string $key) => $this->browser->post('/api/v1/fees/counter/payments', ['students' => [$student], 'entity' => $this->trust, 'amount' => '1000', 'mode' => 'cheque', 'reference' => '00451'.$key, 'key' => "key-{$key}-000000"])
        ->assertCreated()->json('data.receipt_no');

    expect($pay('1'))->toBe('R/26-27/00001');
    $this->browser->post("/api/v1/accounting/books/{$this->trust}/years")->assertCreated();
    $this->travelTo(CarbonImmutable::parse('2027-04-01 10:00', 'Asia/Kolkata'));
    $this->browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    expect($pay('2'))->toBe('R/27-28/00001');
});

it('draws the receipt from what it printed, with the amount in words and the code to check it', function () {
    $recorder = new RecordingGotenberg;
    app()->instance(Gotenberg::class, $recorder);
    $kavya = admitTo($this->browser, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly'], ['Admission Fee', '15000', 'annual']]);
    $this->browser->post('/api/v1/fees/counter/session', ['opening_cash' => '0'])->assertCreated();
    $receipt = $this->browser->post('/api/v1/fees/counter/payments', [
        'students' => [studentOf($this, $kavya)], 'entity' => $this->trust, 'amount' => '60000', 'mode' => 'cheque', 'reference' => '004512', 'key' => 'key-0000000001',
    ])->assertCreated()->json('data');

    $response = $this->browser->get("/api/v1/fees/receipts/{$receipt['id']}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->headers->get('Content-Disposition'))->toContain('receipt-R-26-27-00001.pdf');
    $page = $recorder->last();
    expect($page)->toContain('Receipt No. R/26-27/00001')
        ->toContain('Kavya Murugan')
        ->toContain('Admission Fee – One-time')
        ->toContain('Tuition Fee – Quarter 1')
        ->toContain('Kept as advance')
        ->toContain('Rupees Sixty Thousand Only')
        ->toContain('Ref. 004512');
});

it('lets only the people who may choose the dues choose them', function () {
    $kavya = admitTo($this->browser, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $student = studentOf($this, $kavya);
    $family = $this->browser->get("/api/v1/fees/counter/families/{$student}")->assertOk()->json('data');
    expect($family['children'][0])->toMatchArray(['name' => 'Kavya Murugan', 'enrollment' => $kavya])
        ->and($family['entities'][0])->toMatchArray(['name' => 'Sri Vidya Educational Trust', 'due_now' => '36000.00', 'outstanding' => '48000.00']);
    $quarter3 = collect($family['entities'][0]['dues'])->firstWhere('label', 'Quarter 3')['id'];
    $body = ['students' => [$student], 'entity' => $this->trust, 'amount' => '12000', 'mode' => 'cash', 'allocate' => [['due' => $quarter3, 'amount' => '12000']]];

    $cashier = $this->signIn(self::HOST_CHENNAI, 'selvi@srividya.example');
    $cashier->post('/api/v1/fees/counter/session', ['opening_cash' => '0'])->assertCreated();
    $cashier->post('/api/v1/fees/counter/payments', [...$body, 'key' => 'key-0000000001'])->assertStatus(422)->assertJsonValidationErrors('allocate');

    $this->browser->get('/api/v1/fees/counter')->assertJsonPath('data.can_choose_dues', true);
    $this->browser->post('/api/v1/fees/counter/session', ['opening_cash' => '0'])->assertCreated();
    $this->browser->post('/api/v1/fees/counter/payments', [...$body, 'key' => 'key-0000000002'])->assertCreated();
    expect(paidOf($this, $kavya)[2])->toBe('Tuition Fee Quarter 3: 12000.00 / 0.00 paid');
});

it('finds students and their brothers and sisters paid for by the same guardian', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    $nila = admitTo($b, $this->sections['B'], 'Nila Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    [$kavyaStudent, $nilaStudent] = [studentOf($this, $kavya), studentOf($this, $nila)];
    $father = $b->post("/api/v1/guardians/students/{$kavyaStudent}", ['relation' => 'father', 'is_fee_payer' => true, 'new' => ['full_name' => 'R. Murugan', 'mobile' => '98400 12345', 'language' => 'ta']])
        ->assertCreated()->json('data.guardians.0.guardian.id');
    $b->post("/api/v1/guardians/students/{$nilaStudent}", ['relation' => 'father', 'is_fee_payer' => true, 'guardian' => $father])->assertCreated();

    expect(collect($b->get('/api/v1/fees/counter/find?q=muru')->assertOk()->json('data'))->pluck('name')->all())->toBe(['Kavya Murugan', 'Nila Murugan']);
    expect($b->get('/api/v1/fees/counter/find?q=k')->json('data'))->toBe([]);

    $family = $b->get("/api/v1/fees/counter/families/{$nilaStudent}")->json('data');
    expect(collect($family['children'])->pluck('name')->all())->toBe(['Nila Murugan', 'Kavya Murugan'])
        ->and($family['payers'])->toBe([['id' => $father, 'name' => 'R. Murugan']])
        ->and($family['entities'][0]['due_now'])->toBe('72000.00');

    // One payment for both, from the father: one receipt naming both.
    $b->post('/api/v1/fees/counter/session', ['opening_cash' => '0'])->assertCreated();
    $receipt = $b->post('/api/v1/fees/counter/payments', [
        'students' => [$kavyaStudent, $nilaStudent], 'entity' => $this->trust, 'amount' => '24000', 'mode' => 'cash', 'payer' => $father, 'key' => 'key-0000000001',
    ])->assertCreated()->json('data');
    expect($receipt['students'])->toEqualCanonicalizing(['Kavya Murugan', 'Nila Murugan'])->and($receipt['receipt_no'])->toBe('R/26-27/00001');
});

it('shows a cashier only the receipts of their own sessions, and the Accountant all of them', function () {
    $kavya = admitTo($this->browser, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $student = studentOf($this, $kavya);
    $cashier = $this->signIn(self::HOST_CHENNAI, 'selvi@srividya.example');
    $body = fn (string $key) => ['students' => [$student], 'entity' => $this->trust, 'amount' => '1000', 'mode' => 'cash', 'key' => $key];
    foreach ([[$cashier, 'key-0000000001'], [$this->browser, 'key-0000000002']] as [$who, $key]) {
        $who->post('/api/v1/fees/counter/session', ['opening_cash' => '0'])->assertCreated();
        $who->post('/api/v1/fees/counter/payments', $body($key))->assertCreated();
    }

    $mine = $cashier->get('/api/v1/fees/receipts')->assertOk();
    expect($mine->json('data'))->toHaveCount(1)->and($mine->json('data.0'))->toMatchArray(['receipt_no' => 'R/26-27/00001', 'collected_by' => 'Selvi Rajan'])
        ->and($mine->json('meta.all'))->toBeFalse();
    $theirs = $this->browser->get('/api/v1/fees/receipts')->json('data');
    expect(collect($theirs)->pluck('receipt_no')->all())->toBe(['R/26-27/00002', 'R/26-27/00001']);
    $cashier->get("/api/v1/fees/receipts/{$theirs[0]['id']}/pdf")->assertNotFound();

    $this->browser->get('/api/v1/fees/receipts?from=2026-12-01&to=2027-06-01')->assertStatus(422);
    expect($this->browser->get('/api/v1/fees/receipts?from=2026-12-08&to=2026-12-31')->json('data'))->toBe([]);

    // Without the counter or the receipts, nothing.
    $gopal = $this->makeUser('Gopal Krishnan', email: 'gopal@srividya.example');
    $this->grant($gopal, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($gopal, $this->chennai, ['receptionist']);
    $gopalBrowser = $this->signIn(self::HOST_CHENNAI, 'gopal@srividya.example');
    $gopalBrowser->get('/api/v1/fees/receipts')->assertForbidden();
    $gopalBrowser->get('/api/v1/fees/counter')->assertForbidden();
});

it('refuses in the database a changed receipt, a deleted one, and a payment into a closed session', function () {
    $kavya = admitTo($this->browser, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $this->browser->post('/api/v1/fees/counter/session', ['opening_cash' => '0'])->assertCreated();
    $this->browser->post('/api/v1/fees/counter/payments', ['students' => [studentOf($this, $kavya)], 'entity' => $this->trust, 'amount' => '1000', 'mode' => 'cash', 'key' => 'key-0000000001'])->assertCreated();

    asChennaiAccountant($this, function () use ($kavya) {
        $receipt = Receipt::query()->firstOrFail();
        expect(fn () => Receipt::query()->whereKey($receipt->id)->update(['amount' => '2000.00']))->toThrow(QueryException::class);
        expect(fn () => Receipt::query()->whereKey($receipt->id)->delete())->toThrow(QueryException::class);
        expect(fn () => CashierSession::query()->update(['status' => 'closed']))->toThrow(QueryException::class);

        CashierSession::query()->update(['status' => 'closed', 'closed_at' => now()]);
        $session = CashierSession::query()->firstOrFail();
        expect(fn () => app(Payments::class)->receive(new PaymentRequest(
            students: [StudentEnrollment::query()->where('ulid', $kavya)->firstOrFail()->student],
            entity: LegalEntity::query()->where('name', 'Sri Vidya Educational Trust')->firstOrFail(),
            amount: '1000', mode: PaymentMode::Cash, receivedOn: CarbonImmutable::parse('2026-12-07'), idempotencyKey: 'key-0000000002', cashierSessionId: $session->id,
        )))->toThrow(QueryException::class);
    });
});

it('gives a receipt for money paid when nothing is due, kept as the advance', function () {
    $kavya = admitTo($this->browser, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Admission Fee', '15000', 'annual']]);
    pay($this, [$kavya], '15000');
    $this->browser->post('/api/v1/fees/counter/session', ['opening_cash' => '0'])->assertCreated();

    $receipt = $this->browser->post('/api/v1/fees/counter/payments', ['students' => [studentOf($this, $kavya)], 'entity' => $this->trust, 'amount' => '2000', 'mode' => 'cash', 'key' => 'key-0000000001'])
        ->assertCreated()->json('data');
    expect($receipt)->toMatchArray(['receipt_no' => 'R/26-27/00001', 'amount' => '2000.00', 'students' => ['Kavya Murugan']]);
    expect($this->browser->get("/api/v1/fees/students/{$kavya}")->json('data.advances.0.balance'))->toBe('2000.00');
});
