<?php

use App\Modules\Books\Models\Account;
use App\Modules\Fees\Actions\SaveFeeHead;
use App\Modules\Fees\Contracts\Charge;
use App\Modules\Fees\Contracts\Charges;
use App\Modules\Fees\Models\DemandWaiver;
use App\Modules\Fees\Models\FeeCharge;
use App\Modules\Fees\Models\FeeDemand;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\Students\Models\Student;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Modules\Exceptions\ModuleOff;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\Browser;

/*
| Charges, late fees, waivers and write-offs (decision 117, Phase 4a M3 part B): the charge
| posting API other modules use, charges added by hand, late fees assessed on overdue
| installments, and waivers and write-offs approved through the approval engine before they
| reduce a due.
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
    // A charge head on Other Income (4190), as a school adds one for ID cards and the like.
    $this->idCard = asChennaiAccountant($this, function () {
        $fine = FeeHead::query()->with(['legalEntity', 'bankAccount', 'account'])->where('name', 'Late Fee')->firstOrFail();
        $other = Account::query()->where('legal_entity_id', $fine->legal_entity_id)->where('code', '4190')->firstOrFail();

        return app(SaveFeeHead::class)->save(null, ['name' => 'ID Card', 'kind' => 'charge', 'legal_entity' => $fine->legalEntity->ulid,
            'bank_account' => $fine->bankAccount->ulid, 'account' => $other->ulid])->ulid;
    });
});

// Whatever each test did, the night's controls find the books in step with the fee records (decision 119).
afterEach(function () {
    if (isset($this->setup)) {
        expect(controlFindings($this))->toBe([]);
    }
});

function cashierBrowser(TestCase $t): Browser
{
    return (function () {
        if (! isset($this->cashier)) {
            $this->cashier = $this->makeUser('Selvi Arumugam', '9840077777');
            $this->grant($this->cashier, MemberType::Staff, school: $this->chennai);
            $this->giveRoles($this->cashier, $this->chennai, ['cashier']);
        }

        return $this->signIn(self::HOST_CHENNAI, '9840077777');
    })->call($t);
}

/** A student's due by its label. */
function dueOf(Browser $b, string $enrollment, string $label): array
{
    return collect($b->get("/api/v1/fees/students/{$enrollment}")->assertOk()->json('data.demands'))
        ->filter(fn ($d) => $d['label'] === $label)->sortBy(fn ($d) => $d['status'] === 'cancelled' ? 1 : 0)->first();
}

it('charges a student through the charge posting API, once for its source, in the books, and cancels it while unpaid', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);

    [$first, $again] = asChennaiAccountant($this, function () {
        $student = Student::query()->where('full_name', 'Kavya Murugan')->firstOrFail();
        // A module's own record; a section stands in for a library's lost-book record.
        $record = Section::query()->firstOrFail();
        $charge = new Charge($student, $this->idCard, '150', 'Lost library book', CarbonImmutable::parse('2026-12-20'), $record);

        return [app(Charges::class)->charge($charge), app(Charges::class)->charge($charge)];
    });
    expect($again)->toBe($first);
    expect(demandsOf($b, $kavya)[3])->toBe('ID Card Lost library book: 150.00 − 0.00 = 150.00 open posted');
    expect(collect(feeJournal($this))->last())->toBe('07/12/2026 1410 150.00 0.00, 4190 0.00 150.00');

    // Charged again at another amount while nothing is paid: the due is replaced; then cancelled by the module.
    $replaced = asChennaiAccountant($this, fn () => app(Charges::class)->charge(new Charge(Student::query()->where('full_name', 'Kavya Murugan')->firstOrFail(),
        $this->idCard, '200', 'Lost library book', CarbonImmutable::parse('2026-12-20'), Section::query()->firstOrFail())));
    expect($replaced)->not->toBe($first)
        ->and(collect(feeJournal($this))->slice(-2)->values()->all())->toBe(['07/12/2026 1410 0.00 150.00, 4190 150.00 0.00', '07/12/2026 1410 200.00 0.00, 4190 0.00 200.00']);
    asChennaiAccountant($this, fn () => app(Charges::class)->cancel(Section::query()->firstOrFail(), 'Book found'));
    expect(asChennaiAccountant($this, fn () => FeeDemand::query()->where('source', 'charge')->pluck('status')->map->value->all()))->toBe(['cancelled', 'cancelled'])
        ->and(collect(feeJournal($this))->last())->toBe('07/12/2026 1410 0.00 200.00, 4190 200.00 0.00');

    // Only on a charge or fine head, for an amount, in a year the student is in.
    asChennaiAccountant($this, function () {
        $student = Student::query()->where('full_name', 'Kavya Murugan')->firstOrFail();
        $record = Section::query()->firstOrFail();
        $tuition = FeeHead::query()->where('name', 'Tuition Fee')->value('ulid');
        foreach ([
            new Charge($student, $tuition, '150', 'Wrong head', CarbonImmutable::parse('2026-12-20'), $record),
            new Charge($student, $this->idCard, '0', 'Nothing', CarbonImmutable::parse('2026-12-20'), $record),
            new Charge($student, $this->idCard, '150', 'Before the year', CarbonImmutable::parse('2026-12-20'), $record, CarbonImmutable::parse('2025-12-01')),
        ] as $wrong) {
            expect(fn () => app(Charges::class)->charge($wrong))->toThrow(ValidationException::class);
        }
    });

    // With Fees off there is no ledger to charge.
    $this->switchModule($this->chennai, 'fees', false);
    asChennaiAccountant($this, fn () => expect(fn () => app(Charges::class)->cancel(Section::query()->firstOrFail(), 'x'))->toThrow(ModuleOff::class));
});

it('adds a charge by hand and cancels it while unpaid, and only one added by hand', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $body = ['head' => $this->idCard, 'label' => 'Replacement ID card', 'amount' => '150', 'due_on' => '2026-12-15', 'reason' => 'Lost on the school trip'];

    $page = $b->post("/api/v1/fees/students/{$kavya}/charges", $body)->assertCreated();
    expect($page->json('data.charge_heads'))->toBe([['id' => $this->setup['heads']['Cheque Bounce Charge'], 'name' => 'Cheque Bounce Charge'], ['id' => $this->idCard, 'name' => 'ID Card'], ['id' => $this->setup['heads']['Late Fee'], 'name' => 'Late Fee']]);
    $card = dueOf($b, $kavya, 'Replacement ID card');
    expect($card)->toMatchArray(['amount' => '150.00', 'due_on' => '2026-12-15', 'source' => 'charge', 'by_hand' => true, 'books' => 'posted']);

    $b->post("/api/v1/fees/students/{$kavya}/charges", [...$body, 'head' => $this->setup['heads']['Tuition Fee']])->assertStatus(422)->assertJsonValidationErrors('head');
    $b->post("/api/v1/fees/students/{$kavya}/charges", [...$body, 'due_on' => '2026-12-01'])->assertStatus(422)->assertJsonValidationErrors('due_on');
    $b->post("/api/v1/fees/students/{$kavya}/charges", [...$body, 'amount' => '-5'])->assertStatus(422)->assertJsonValidationErrors('amount');
    cashierBrowser($this)->post("/api/v1/fees/students/{$kavya}/charges", $body)->assertForbidden();

    $q1 = dueOf($b, $kavya, 'Quarter 1');
    $b->post("/api/v1/fees/dues/{$q1['id']}/cancel", ['reason' => 'Wrong'])->assertStatus(422)->assertJsonValidationErrors('demand');
    $b->post("/api/v1/fees/dues/{$card['id']}/cancel", ['reason' => 'Card found'])->assertOk();
    expect(dueOf($b, $kavya, 'Replacement ID card'))->toMatchArray(['status' => 'cancelled', 'cancel_reason' => 'Card found']);
    expect(asChennaiAccountant($this, fn () => FeeCharge::query()->count()))->toBe(1);
});

it('assesses late fees on overdue installments, grows them while untouched, and leaves a waived one', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $assess = fn (Browser $as) => $as->post('/api/v1/fees/late-fees/assess', ['year' => $this->setup['year']]);

    $assess($b)->assertStatus(422)->assertJsonValidationErrors('year');
    $b->post('/api/v1/fees/late-fee-rules', ['academic_year' => $this->setup['year'], 'name' => 'Late payment', 'heads' => [], 'mode' => 'per_day', 'amount' => '1',
        'grace_days' => 7, 'cap_amount' => '500', 'fine_head' => $this->setup['heads']['Late Fee']])->assertCreated();

    // ₹1 a day after 7 days. On 7 December: Quarter 1 (due 10 April) is 241 days late, Quarter 2 150, Quarter 3 58; Quarter 4 is not due yet.
    expect(collect($b->get("/api/v1/fees/students/{$kavya}")->json('data.demands'))->pluck('late_fee_estimate')->all())->toBe(['234.00', '143.00', '51.00', null]);
    $assess($b)->assertOk()->assertJsonPath('assessed', ['raised' => 3, 'changed' => 0]);
    $late = dueOf($b, $kavya, 'Late fee: Tuition Fee Quarter 3');
    expect($late)->toMatchArray(['amount' => '51.00', 'source' => 'late_fee', 'head_kind' => 'fine', 'due_on' => '2026-12-07', 'books' => 'posted'])
        ->and(dueOf($b, $kavya, 'Quarter 3')['late_fee'])->toBe('51.00')
        ->and(collect(feeJournal($this))->last())->toBe('07/12/2026 1410 51.00 0.00, 4210 0.00 51.00');
    $assess($b)->assertOk()->assertJsonPath('assessed', ['raised' => 0, 'changed' => 0]);

    // Waived in full, under ₹500: approved at once.
    $b->post("/api/v1/fees/dues/{$late['id']}/waivers", ['kind' => 'waiver', 'amount' => '51', 'reason' => 'First time late'])
        ->assertCreated()->assertJsonPath('waiver.status', 'approved');
    expect(dueOf($b, $kavya, 'Late fee: Tuition Fee Quarter 3'))->toMatchArray(['status' => 'waived', 'adjusted' => '51.00', 'outstanding' => '0.00'])
        ->and(collect(feeJournal($this))->last())->toBe('07/12/2026 4910 51.00 0.00, 1410 0.00 51.00');

    // Five days on, the two untouched late fees have grown and replace those before; the waived one is left.
    $this->travelTo(now()->setDate(2026, 12, 12)->setTime(10, 0));
    $b = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $assess($b)->assertOk()->assertJsonPath('assessed', ['raised' => 0, 'changed' => 2]);
    expect(dueOf($b, $kavya, 'Late fee: Tuition Fee Quarter 1')['amount'])->toBe('239.00')
        ->and(dueOf($b, $kavya, 'Late fee: Tuition Fee Quarter 3')['status'])->toBe('waived');
    $assess(cashierBrowser($this))->assertForbidden();
});

it('waits for the Accountant on a waiver above ₹500 and for the Principal on every write-off', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $b->post("/api/v1/fees/students/{$kavya}/charges", ['head' => $this->idCard, 'label' => 'Bus pass', 'amount' => '2000', 'due_on' => '2026-12-15', 'reason' => 'New pass'])->assertCreated();
    $pass = dueOf($b, $kavya, 'Bus pass');
    $q1 = dueOf($b, $kavya, 'Quarter 1');
    $selvi = cashierBrowser($this);

    // The cashier asks for neither yet (with the counter, M4).
    $selvi->post("/api/v1/fees/dues/{$pass['id']}/waivers", ['kind' => 'waiver', 'amount' => '100', 'reason' => 'x'])->assertForbidden();
    $selvi->post("/api/v1/fees/dues/{$q1['id']}/waivers", ['kind' => 'write_off', 'amount' => '100', 'reason' => 'x'])->assertForbidden();

    // A second accountant asks to waive ₹1,500: above ₹500, so it waits for an Accountant, not the one who asked.
    $anitha = $this->makeUser('Anitha Krishnan', '9840055555');
    $this->grant($anitha, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($anitha, $this->chennai, ['accountant']);
    $second = $this->signIn(self::HOST_CHENNAI, '9840055555');
    $second->post("/api/v1/fees/dues/{$pass['id']}/waivers", ['kind' => 'waiver', 'amount' => '1500', 'reason' => 'Family hardship'])
        ->assertCreated()->assertJsonPath('waiver.status', 'waiting');
    expect(dueOf($b, $kavya, 'Bus pass'))->toMatchArray(['waiting' => 'waiver', 'adjusted' => '0.00']);
    $second->post("/api/v1/fees/dues/{$pass['id']}/waivers", ['kind' => 'waiver', 'amount' => '100', 'reason' => 'Again'])->assertStatus(422)->assertJsonValidationErrors('amount');
    expect($second->get('/api/v1/approvals?box=waiting')->json('data'))->toBe([]);
    $request = collect($b->get('/api/v1/approvals?box=waiting')->json('data'))->sole();
    expect($request['amount'])->toBe('1500.00');
    $b->post("/api/v1/approvals/{$request['id']}/approve")->assertOk();
    expect(dueOf($b, $kavya, 'Bus pass'))->toMatchArray(['status' => 'open', 'adjusted' => '1500.00', 'outstanding' => '500.00', 'waiting' => null]);

    // Fees from the structures take a concession, not a waiver; nothing more than is left.
    $b->post("/api/v1/fees/dues/{$q1['id']}/waivers", ['kind' => 'waiver', 'amount' => '100', 'reason' => 'x'])->assertStatus(422)->assertJsonValidationErrors('kind');
    $b->post("/api/v1/fees/dues/{$q1['id']}/waivers", ['kind' => 'write_off', 'amount' => '12000.01', 'reason' => 'x'])->assertStatus(422)->assertJsonValidationErrors('amount');

    // Writing off Quarter 1 waits for the Principal, who approves: Bad Debts Written Off (5910).
    $b->post("/api/v1/fees/dues/{$q1['id']}/waivers", ['kind' => 'write_off', 'amount' => '12000', 'reason' => 'Family moved away; not traceable'])
        ->assertCreated()->assertJsonPath('waiver.status', 'waiting');
    principalDecidesLatest($this, true);
    expect(dueOf($b, $kavya, 'Quarter 1'))->toMatchArray(['status' => 'waived', 'outstanding' => '0.00'])
        ->and(collect(feeJournal($this))->last())->toBe('07/12/2026 5910 12000.00 0.00, 1410 0.00 12000.00');

    // A concession given later takes nothing off what was written off, and its share off the rest.
    $types = collect($b->post('/api/v1/fees/concession-types/usual', ['keys' => ['sibling']])->json('data.types'))->pluck('id', 'name');
    $b->post("/api/v1/fees/students/{$kavya}/concessions", ['type' => $types['Sibling concession'], 'head' => $this->setup['heads']['Tuition Fee'], 'mode' => 'percent',
        'value' => '10', 'valid_from' => '2026-04-01', 'reason' => 'Elder brother in Class 11'])->assertCreated()->assertJsonPath('concession.status', 'approved');
    expect(dueOf($b, $kavya, 'Quarter 1'))->toMatchArray(['adjusted' => '12000.00', 'outstanding' => '0.00'])
        ->and(dueOf($b, $kavya, 'Quarter 2'))->toMatchArray(['adjusted' => '1200.00', 'outstanding' => '10800.00']);

    // A write-off of the bus pass waits; meanwhile the charge is cancelled, so it cannot be approved, and is rejected.
    $b->post("/api/v1/fees/dues/{$pass['id']}/waivers", ['kind' => 'write_off', 'amount' => '500', 'reason' => 'Left the bus'])->assertCreated();
    $b->post("/api/v1/fees/dues/{$pass['id']}/cancel", ['reason' => 'Pass returned'])->assertOk();
    $principal = structurePrincipal($this);
    $waiting = collect($principal->get('/api/v1/approvals?box=waiting')->json('data'))->sole();
    $principal->post("/api/v1/approvals/{$waiting['id']}/approve")->assertStatus(422);
    $principal->post("/api/v1/approvals/{$waiting['id']}/reject", ['comment' => 'Charge cancelled'])->assertOk();
    expect(collect(dueOf($b, $kavya, 'Bus pass')['requests'])->pluck('status')->all())->toBe(['approved', 'rejected']);
});

it('keeps charges and waivers final in the database', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $b->post("/api/v1/fees/students/{$kavya}/charges", ['head' => $this->idCard, 'label' => 'ID card', 'amount' => '150', 'due_on' => '2026-12-15', 'reason' => 'Lost'])->assertCreated();
    $b->post('/api/v1/fees/dues/'.dueOf($b, $kavya, 'ID card')['id'].'/waivers', ['kind' => 'waiver', 'amount' => '50', 'reason' => 'Part'])->assertCreated();

    asChennaiAccountant($this, function () {
        $charge = FeeCharge::query()->firstOrFail();
        $waiver = DemandWaiver::query()->firstOrFail();
        $row = collect($waiver->getAttributes())->except(['id', 'ulid', 'status', 'decided_at'])->all();
        foreach ([
            'permission denied' => fn () => DB::table('fee_charges')->where('id', $charge->id)->update(['amount' => '100.00']),
            'permission denied for table fee_charges' => fn () => DB::table('fee_charges')->where('id', $charge->id)->delete(),
            'waiver_starts_waiting' => fn () => DB::table('demand_waivers')->insert([...$row, 'ulid' => (string) str()->ulid(), 'status' => 'approved', 'decided_at' => now()]),
            'waiver_final' => fn () => DB::table('demand_waivers')->where('id', $waiver->id)->update(['amount' => '40.00']),
            'waiver_decided' => fn () => DB::table('demand_waivers')->where('id', $waiver->id)->update(['status' => 'rejected']),
            'permission denied for table demand_waivers' => fn () => DB::table('demand_waivers')->where('id', $waiver->id)->delete(),
        ] as $why => $refused) {
            expect(fn () => DB::transaction($refused))->toThrow(QueryException::class, $why);
        }
    });
});

/** The Principal decides the latest request waiting for them. */
function principalDecidesLatest(TestCase $t, bool $approve): void
{
    $principal = structurePrincipal($t);
    $request = collect($principal->get('/api/v1/approvals?box=waiting')->json('data'))->last();
    $principal->post("/api/v1/approvals/{$request['id']}/".($approve ? 'approve' : 'reject'), ['comment' => 'Decided'])->assertOk();
}
