<?php

use App\Modules\Fees\Enums\LateFeeMode;
use App\Modules\Fees\Models\LateFeeRule;
use App\Modules\Fees\Models\StudentConcession;
use App\Modules\Fees\Support\LateFees;
use App\Modules\SchoolSetup\Models\Section;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\Browser;

/*
| Concessions and late fee rules (decision 114, Phase 4a M2 part D): kinds of concession, a
| concession asked for a student and approved at once below ₹5,000 of the year's fees or by the
| Principal above it, fixed amounts taken off before percentages and never below zero, ending one
| early; late fee rules, one per fee head a year, and the calculator the ledger will use.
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
    $types = $this->browser->post('/api/v1/fees/concession-types/usual', ['keys' => ['sibling', 'staff_ward', 'merit', 'need']])->assertOk();
    $this->types = collect($types->json('data.types'))->pluck('id', 'name')->all();
});

// Whatever each test did, the night's controls find the books in step with the fee records (decision 119).
afterEach(function () {
    if (isset($this->setup)) {
        expect(controlFindings($this))->toBe([]);
    }
});

/** Asks for a concession on a student; answers the response. */
function concede(Browser $b, string $enrollment, array $body): TestResponse
{
    return $b->post("/api/v1/fees/students/{$enrollment}/concessions", ['valid_from' => '2026-04-01', 'reason' => 'As the school decided', ...$body]);
}

/** Each installment as "head label: concession → net". */
function concessionLines(Browser $b, string $enrollment): array
{
    return collect($b->get("/api/v1/fees/students/{$enrollment}")->assertOk()->json('data.lines'))
        ->map(fn ($l) => "{$l['head']['name']} {$l['label']}: {$l['concession']} → {$l['net']}")->all();
}

/** The Principal decides the latest request waiting for them. */
function principalDecides(TestCase $t, bool $approve): array
{
    $principal = structurePrincipal($t);
    $request = collect($principal->get('/api/v1/approvals?box=waiting')->json('data'))->last();
    $principal->post("/api/v1/approvals/{$request['id']}/".($approve ? 'approve' : 'reject'), ['comment' => 'Not this year'])->assertOk();

    return $request;
}

it('approves a concession at once below ₹5,000 of the year\'s fees, and waits for the Principal above it', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly'], ['Admission Fee', '15000', 'annual']]);
    $tuition = $this->setup['heads']['Tuition Fee'];

    // 10% of ₹48,000 is ₹4,800: approved at once.
    concede($b, $kavya, ['type' => $this->types['Sibling concession'], 'head' => $tuition, 'mode' => 'percent', 'value' => '10'])
        ->assertCreated()->assertJsonPath('concession.status', 'approved')->assertJsonPath('data.total', '58200.00')
        ->assertJsonPath('data.gross', '63000.00')->assertJsonPath('data.concession', '4800.00');
    expect(structurePrincipal($this)->get('/api/v1/approvals?box=waiting')->json('data'))->toBe([]);

    // Half of every head after the sibling concession: ₹21,600 of tuition and ₹7,500 of admission. The Principal decides.
    concede($b, $kavya, ['type' => $this->types['Staff ward concession'], 'mode' => 'percent', 'value' => '50'])
        ->assertCreated()->assertJsonPath('concession.status', 'waiting')->assertJsonPath('concession.head', null)->assertJsonPath('data.total', '58200.00');
    $request = principalDecides($this, true);
    $payload = structurePrincipal($this)->get("/api/v1/approvals/{$request['id']}")->assertOk()->json('data.payload');
    expect($request['amount'])->toBe('29100.00')->and($payload['student'])->toBe('Kavya Murugan')->and($payload['concession'])->toBe('50.00%')
        ->and($payload['head'])->toBe('All fee heads but deposits');

    expect(concessionLines($b, $kavya))->toBe([
        'Admission Fee One-time: 7500.00 → 7500.00',
        'Tuition Fee Quarter 1: 6600.00 → 5400.00',
        'Tuition Fee Quarter 2: 6600.00 → 5400.00',
        'Tuition Fee Quarter 3: 6600.00 → 5400.00',
        'Tuition Fee Quarter 4: 6600.00 → 5400.00',
    ]);
    $b->get("/api/v1/fees/students/{$kavya}")->assertJsonPath('data.total', '29100.00')->assertJsonPath('data.concessions.1.status', 'approved');
    // The section's list and the year's concessions show them.
    $list = $b->get("/api/v1/fees/students?year={$this->setup['year']}&section={$this->sections['A']}")->assertOk();
    expect($list->json('data.0.concession'))->toBe('33900.00')->and($list->json('data.0.total'))->toBe('29100.00');
    $all = $b->get('/api/v1/fees/concessions')->assertOk();
    expect(collect($all->json('data'))->map(fn ($c) => [$c['type']['name'], $c['status'], $c['student']['name']])->all())->toBe([
        ['Staff ward concession', 'approved', 'Kavya Murugan'],
        ['Sibling concession', 'approved', 'Kavya Murugan'],
    ]);
});

it('takes fixed amounts off before percentages, never below zero, and leaves rejected and withdrawn ones out', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly'], ['Admission Fee', '15000', 'annual']]);
    $tuition = $this->setup['heads']['Tuition Fee'];
    $need = $this->types['Need-based concession'];

    // Rejected: nothing is taken off.
    concede($b, $kavya, ['type' => $need, 'head' => $tuition, 'mode' => 'fixed', 'value' => '15000'])->assertCreated()->assertJsonPath('concession.status', 'waiting');
    expect(principalDecides($this, false)['amount'])->toBe('48000.00');
    $b->get("/api/v1/fees/students/{$kavya}")->assertJsonPath('data.total', '63000.00')->assertJsonPath('data.concessions.0.status', 'rejected');

    // ₹2,000 off each quarter, then 10% of what is left: ₹1,000, not ₹1,200.
    concede($b, $kavya, ['type' => $need, 'head' => $tuition, 'mode' => 'fixed', 'value' => '2000'])->assertCreated()->assertJsonPath('concession.status', 'waiting');
    principalDecides($this, true);
    concede($b, $kavya, ['type' => $this->types['Sibling concession'], 'head' => $tuition, 'mode' => 'percent', 'value' => '10'])
        ->assertCreated()->assertJsonPath('concession.status', 'approved')->assertJsonPath('data.concession', '12000.00');
    expect(concessionLines($b, $kavya)[1])->toBe('Tuition Fee Quarter 1: 3000.00 → 9000.00');

    // ₹11,000 more takes what is left of each quarter and no more.
    concede($b, $kavya, ['type' => $need, 'head' => $tuition, 'mode' => 'fixed', 'value' => '11000'])->assertCreated();
    expect(principalDecides($this, true)['amount'])->toBe('36000.00');
    expect(concessionLines($b, $kavya))->toContain('Tuition Fee Quarter 1: 12000.00 → 0.00', 'Admission Fee One-time: 0.00 → 15000.00');
    $b->get("/api/v1/fees/students/{$kavya}")->assertJsonPath('data.total', '15000.00');
    // Nothing left to take off tuition.
    concede($b, $kavya, ['type' => $this->types['Merit scholarship'], 'head' => $tuition, 'mode' => 'percent', 'value' => '25'])
        ->assertStatus(422)->assertJsonValidationErrors('valid_from');

    // Withdrawn by the accountant who asked: nothing is taken off.
    concede($b, $kavya, ['type' => $need, 'head' => $this->setup['heads']['Admission Fee'], 'mode' => 'fixed', 'value' => '6000'])->assertCreated()->assertJsonPath('concession.status', 'waiting');
    $mine = collect($b->get('/api/v1/approvals?box=mine')->json('data'))->firstWhere('status', 'pending');
    $b->post("/api/v1/approvals/{$mine['id']}/cancel", ['comment' => 'Asked by mistake'])->assertOk();
    $page = $b->get("/api/v1/fees/students/{$kavya}")->assertJsonPath('data.total', '15000.00');
    expect(collect($page->json('data.concessions'))->pluck('status')->all())->toBe(['rejected', 'approved', 'approved', 'approved', 'withdrawn']);
});

it('ends a concession after a day, checks what is asked, and keeps concessions final in the database', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    $tamil = admitTo($b, $this->sections['B'], 'Lakshmi Prabhu', '2026-04-01');
    approvedStructure($this, 'Class 9 English medium', ['mediums' => ['en']], [['Tuition Fee', '48000', 'quarterly'], ['Admission Fee', '15000', 'annual']]);
    $tuition = $this->setup['heads']['Tuition Fee'];
    $sibling = $this->types['Sibling concession'];

    $id = concede($b, $kavya, ['type' => $sibling, 'head' => $tuition, 'mode' => 'percent', 'value' => '10'])->assertCreated()->json('concession.id');
    // Ended after September: Quarters 3 and 4 are charged in full again.
    $b->post("/api/v1/fees/concessions/{$id}/end", ['ended_on' => '2027-03-31', 'reason' => 'Brother left'])->assertStatus(422)->assertJsonValidationErrors('ended_on');
    $b->post("/api/v1/fees/concessions/{$id}/end", ['ended_on' => '2026-09-30', 'reason' => 'Brother left'])->assertOk()
        ->assertJsonPath('data.total', '60600.00')->assertJsonPath('data.concessions.0.ended_on', '2026-09-30');
    expect(concessionLines($b, $kavya))->toContain('Tuition Fee Quarter 2: 1200.00 → 10800.00', 'Tuition Fee Quarter 3: 0.00 → 12000.00');
    $b->post("/api/v1/fees/concessions/{$id}/end", ['ended_on' => '2026-10-31', 'reason' => 'Again'])->assertStatus(422)->assertJsonValidationErrors('ended_on');

    // What is asked is checked.
    concede($b, $kavya, ['type' => $sibling, 'head' => $tuition, 'mode' => 'percent', 'value' => '150'])->assertStatus(422)->assertJsonValidationErrors('value');
    concede($b, $kavya, ['type' => $sibling, 'head' => $tuition, 'mode' => 'percent', 'value' => '0'])->assertStatus(422)->assertJsonValidationErrors('value');
    concede($b, $kavya, ['type' => $sibling, 'head' => $this->setup['heads']['Caution Deposit'], 'mode' => 'percent', 'value' => '10'])->assertStatus(422)->assertJsonValidationErrors('head');
    concede($b, $kavya, ['type' => $sibling, 'mode' => 'percent', 'value' => '10', 'valid_from' => '2027-04-01'])->assertStatus(422)->assertJsonValidationErrors('valid_from');
    concede($b, $kavya, ['type' => $sibling, 'mode' => 'percent', 'value' => '10', 'valid_to' => '2026-03-01'])->assertStatus(422)->assertJsonValidationErrors('valid_to');
    concede($b, $tamil, ['type' => $sibling, 'mode' => 'percent', 'value' => '10'])->assertStatus(422)->assertJsonValidationErrors('type');
    $b->post("/api/v1/fees/concession-types/{$sibling}/archive")->assertOk();
    concede($b, $kavya, ['type' => $sibling, 'mode' => 'percent', 'value' => '10'])->assertStatus(422)->assertJsonValidationErrors('type');
    $b->post("/api/v1/fees/concession-types/{$sibling}/restore")->assertOk();

    // Kinds: names are unique, and a usual amount needs its mode.
    $b->post('/api/v1/fees/concession-types', ['name' => 'sibling CONCESSION', 'kind' => 'sibling'])->assertStatus(422)->assertJsonValidationErrors('name');
    $b->post('/api/v1/fees/concession-types', ['name' => 'Sports quota', 'kind' => 'merit', 'default_value' => '20'])->assertStatus(422)->assertJsonValidationErrors('default_value');
    $b->post('/api/v1/fees/concession-types', ['name' => 'Sports quota', 'kind' => 'merit', 'default_mode' => 'percent', 'default_value' => '120'])->assertStatus(422)->assertJsonValidationErrors('default_value');
    $types = $b->post('/api/v1/fees/concession-types', ['name' => 'Sports quota', 'kind' => 'merit', 'default_mode' => 'fixed', 'default_value' => '3000'])->assertCreated();
    expect(collect($types->json('data.types'))->firstWhere('name', 'Sports quota')['default_value'])->toBe('3000.00')
        ->and(collect($types->json('data.usual'))->every(fn ($u) => $u['exists']))->toBeTrue();

    // The database refuses what the screens never do.
    asChennaiAccountant($this, function () {
        $concession = StudentConcession::query()->firstOrFail();
        $deposit = DB::table('fee_heads')->where('name', 'Caution Deposit')->value('id');
        foreach ([
            fn () => DB::table('student_concessions')->where('id', $concession->id)->update(['value' => '20.00']),
            fn () => DB::table('student_concessions')->where('id', $concession->id)->update(['status' => 'rejected']),
            fn () => DB::table('student_concessions')->where('id', $concession->id)->update(['ended_on' => '2026-10-31']),
            fn () => DB::table('student_concessions')->where('id', $concession->id)->delete(),
            fn () => DB::table('student_concessions')->insert([...collect($concession->getAttributes())->except(['id', 'ulid', 'status', 'decided_at', 'ended_on', 'end_reason', 'created_at', 'updated_at'])->all(),
                'ulid' => (string) str()->ulid(), 'status' => 'approved']),
            fn () => DB::table('student_concessions')->insert([...collect($concession->getAttributes())->except(['id', 'ulid', 'status', 'decided_at', 'ended_on', 'end_reason', 'created_at', 'updated_at'])->all(),
                'ulid' => (string) str()->ulid(), 'fee_head_id' => $deposit]),
            fn () => DB::table('student_concessions')->insert([...collect($concession->getAttributes())->except(['id', 'ulid', 'status', 'decided_at', 'ended_on', 'end_reason', 'created_at', 'updated_at'])->all(),
                'ulid' => (string) str()->ulid(), 'mode' => 'percent', 'value' => '101.00']),
            fn () => DB::table('concession_types')->delete(),
        ] as $refused) {
            expect(fn () => DB::transaction($refused))->toThrow(QueryException::class);
        }
    });
});

it('lets the cashier see concessions but not give them, and closes them with Fees off', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $id = concede($b, $kavya, ['type' => $this->types['Sibling concession'], 'mode' => 'percent', 'value' => '10'])->assertCreated()->json('concession.id');

    $cashier = $this->makeUser('Selvi Arumugam', '9840077777');
    $this->grant($cashier, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($cashier, $this->chennai, ['cashier']);
    $selvi = $this->signIn(self::HOST_CHENNAI, '9840077777');
    $selvi->get('/api/v1/fees/concessions')->assertOk()->assertJsonCount(1, 'data');
    $selvi->get("/api/v1/fees/students/{$kavya}")->assertOk()->assertJsonPath('data.total', '43200.00');
    concede($selvi, $kavya, ['type' => $this->types['Sibling concession'], 'mode' => 'percent', 'value' => '10'])->assertForbidden();
    $selvi->post("/api/v1/fees/concessions/{$id}/end", ['ended_on' => '2026-09-30', 'reason' => 'x'])->assertForbidden();
    $selvi->post('/api/v1/fees/concession-types', ['name' => 'Sports quota', 'kind' => 'merit'])->assertForbidden();

    $this->switchModule($this->chennai, 'fees', false);
    $b->get('/api/v1/fees/concessions')->assertStatus(403)->assertJsonPath('code', 'module_off');
});

it('works out late fees: one amount, by the day after the grace days, or by slab, never above the cap', function () {
    $rule = fn (array $a) => new LateFeeRule(['grace_days' => 0, 'cap_amount' => null, 'amount' => null, 'slabs' => null, ...$a]);

    $flat = $rule(['mode' => LateFeeMode::Flat, 'amount' => '100.00', 'grace_days' => 5]);
    expect(LateFees::amount($flat, 5))->toBe('0.00')->and(LateFees::amount($flat, 6))->toBe('100.00')->and(LateFees::amount($flat, 200))->toBe('100.00');

    $daily = $rule(['mode' => LateFeeMode::PerDay, 'amount' => '10.00', 'grace_days' => 7, 'cap_amount' => '500.00']);
    expect(LateFees::amount($daily, 7))->toBe('0.00')->and(LateFees::amount($daily, 10))->toBe('30.00')
        ->and(LateFees::amount($daily, 57))->toBe('500.00')->and(LateFees::amount($daily, 120))->toBe('500.00');

    $slabs = $rule(['mode' => LateFeeMode::Slab, 'slabs' => [['days' => 30, 'amount' => '250.00'], ['days' => 0, 'amount' => '50.00'], ['days' => 15, 'amount' => '100.00']], 'cap_amount' => '200.00']);
    expect(LateFees::amount($slabs, 0))->toBe('0.00')->and(LateFees::amount($slabs, 1))->toBe('50.00')->and(LateFees::amount($slabs, 15))->toBe('50.00')
        ->and(LateFees::amount($slabs, 16))->toBe('100.00')->and(LateFees::amount($slabs, 31))->toBe('200.00');
});

it('keeps one late fee rule a fee head a year, on a fine head, and shows what each would charge', function () {
    $b = $this->browser;
    $heads = $this->setup['heads'];
    $year = $this->setup['year'];
    $body = fn (array $more) => ['academic_year' => $year, 'name' => 'Late payment', 'heads' => [], 'mode' => 'per_day', 'amount' => '10', 'grace_days' => 7, 'cap_amount' => '500', 'fine_head' => $heads['Late Fee'], ...$more];

    $page = $b->post('/api/v1/fees/late-fee-rules', $body([]))->assertCreated();
    expect($page->json('data.0.examples'))->toBe([['days' => 8, 'amount' => '10.00'], ['days' => 15, 'amount' => '80.00'], ['days' => 30, 'amount' => '230.00'], ['days' => 60, 'amount' => '500.00'], ['days' => 90, 'amount' => '500.00']])
        ->and($page->json('meta.fine_heads'))->toBe([['id' => $heads['Late Fee'], 'name' => 'Late Fee'], ['id' => $heads['Cheque Bounce Charge'], 'name' => 'Cheque Bounce Charge']]);
    $all = $page->json('data.0.id');

    // A rule for all heads overlaps any other this year; another year is free.
    $tuitionRule = $body(['name' => 'Tuition late fee', 'heads' => [$heads['Tuition Fee']], 'mode' => 'slab', 'amount' => null, 'slabs' => [['days' => 0, 'amount' => '100'], ['days' => 30, 'amount' => '300']]]);
    $b->post('/api/v1/fees/late-fee-rules', $tuitionRule)->assertStatus(422)->assertJsonValidationErrors('heads');
    $b->post('/api/v1/fees/late-fee-rules', [...$tuitionRule, 'academic_year' => $this->setup['next']])->assertCreated();
    $b->post("/api/v1/fees/late-fee-rules/{$all}/archive")->assertOk()->assertJsonPath('data.0.archived', true);
    $tuition = collect($b->post('/api/v1/fees/late-fee-rules', $tuitionRule)->assertCreated()->json('data'))->firstWhere('name', 'Tuition late fee');
    expect($tuition['examples'])->toBe([['days' => 8, 'amount' => '100.00'], ['days' => 15, 'amount' => '100.00'], ['days' => 30, 'amount' => '100.00'], ['days' => 60, 'amount' => '300.00'], ['days' => 90, 'amount' => '300.00']]);
    $b->post("/api/v1/fees/late-fee-rules/{$all}/restore")->assertStatus(422)->assertJsonValidationErrors('heads');

    // What is asked is checked.
    $b->post('/api/v1/fees/late-fee-rules', $body(['name' => 'Tuition late fee', 'heads' => [$heads['Computer Fee']]]))->assertStatus(422)->assertJsonValidationErrors('name');
    $b->post('/api/v1/fees/late-fee-rules', $body(['name' => 'Computer', 'heads' => [$heads['Computer Fee']], 'fine_head' => $heads['Tuition Fee']]))->assertStatus(422)->assertJsonValidationErrors('fine_head');
    $b->post('/api/v1/fees/late-fee-rules', $body(['name' => 'Computer', 'heads' => [$heads['Caution Deposit']]]))->assertStatus(422)->assertJsonValidationErrors('heads');
    $b->post('/api/v1/fees/late-fee-rules', $body(['name' => 'Computer', 'heads' => [$heads['Computer Fee']], 'mode' => 'slab', 'amount' => null]))->assertStatus(422)->assertJsonValidationErrors('slabs');
    $b->post('/api/v1/fees/late-fee-rules', $body(['name' => 'Computer', 'heads' => [$heads['Computer Fee']], 'amount' => null]))->assertStatus(422)->assertJsonValidationErrors('amount');
    $b->post('/api/v1/fees/late-fee-rules', $body(['name' => 'Computer', 'heads' => [$heads['Computer Fee']], 'mode' => 'slab', 'amount' => null, 'slabs' => [['days' => 5, 'amount' => '10'], ['days' => 5, 'amount' => '20']]]))
        ->assertStatus(422)->assertJsonValidationErrors('slabs');
    $b->put("/api/v1/fees/late-fee-rules/{$tuition['id']}", [...$tuitionRule, 'academic_year' => $year])->assertStatus(422)->assertJsonValidationErrors('academic_year');
    $b->put("/api/v1/fees/late-fee-rules/{$tuition['id']}", collect($tuitionRule)->except('academic_year')->merge(['grace_days' => 3])->all())->assertOk()
        ->assertJsonPath('data.0.name', 'Tuition late fee')->assertJsonPath('data.0.grace_days', 3);

    // The cashier sees the rules but cannot change them; the database keeps them.
    $cashier = $this->makeUser('Selvi Arumugam', '9840077777');
    $this->grant($cashier, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($cashier, $this->chennai, ['cashier']);
    $selvi = $this->signIn(self::HOST_CHENNAI, '9840077777');
    $selvi->get('/api/v1/fees/late-fee-rules')->assertOk()->assertJsonCount(2, 'data');
    $selvi->post('/api/v1/fees/late-fee-rules', $body(['name' => 'Computer', 'heads' => [$heads['Computer Fee']]]))->assertForbidden();
    asChennaiAccountant($this, function () {
        expect(fn () => DB::transaction(fn () => DB::table('late_fee_rules')->delete()))->toThrow(QueryException::class);
        $tuitionId = DB::table('fee_heads')->where('name', 'Tuition Fee')->value('id');
        expect(fn () => DB::transaction(fn () => DB::table('late_fee_rules')->update(['fee_head_id' => $tuitionId])))->toThrow(QueryException::class);
    });
});
