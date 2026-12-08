<?php

use App\Modules\Books\Models\JournalEntry;
use App\Modules\Books\Models\JournalLine;
use App\Modules\Fees\Demands\Demands;
use App\Modules\Fees\Models\DemandAdjustment;
use App\Modules\Fees\Models\FeeDemand;
use App\Modules\SchoolSetup\Enums\AccountingBasis;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\Students\Models\Student;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Browser;

/*
| The student ledger's demands (decision 116, Phase 4a M3 part A): raised from each student's fee
| plans, reduced by approved concessions as adjustments, cancelled or reversed (never changed)
| when the plans or concessions change, and put in the books when their accrual date comes.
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

/** As the night's run for the school: no one signed in. */
function asNightlyRun(TestCase $t, Closure $work): mixed
{
    return (fn () => app(Tenancy::class)->run(TenantContext::school($this->chennai->organization_id, $this->chennai->id), $work))->call($t);
}

/** A student's demands as "head label: amount − adjusted = outstanding status books", cancelled ones too. */
function demandsOf(Browser $b, string $enrollment): array
{
    return collect($b->get("/api/v1/fees/students/{$enrollment}")->assertOk()->json('data.demands'))
        ->map(fn ($d) => "{$d['head']['name']} {$d['label']}: {$d['amount']} − {$d['adjusted']} = {$d['outstanding']} {$d['status']} {$d['books']}")->all();
}

/** The fee entries of the trust's journal: date, then each line as "code debit credit". */
function feeJournal(TestCase $t): array
{
    return asChennaiAccountant($t, fn () => JournalEntry::query()->with(['lines' => fn ($q) => $q->orderBy('id'), 'lines.account'])
        ->whereIn('source_type', [(new FeeDemand)->getMorphClass(), (new DemandAdjustment)->getMorphClass()])->orderBy('id')->get()
        ->map(fn (JournalEntry $e) => $e->entry_date->format('d/m/Y').' '.$e->lines->map(fn (JournalLine $l) => "{$l->account->code} {$l->debit} {$l->credit}")->implode(', '))->all());
}

/** What the student owes in the books: Fees Receivable, debits less credits. */
function receivable(TestCase $t): string
{
    return asChennaiAccountant($t, fn () => (string) JournalLine::query()->whereHas('account', fn ($q) => $q->where('code', '1410'))->get()
        ->reduce(fn ($sum, JournalLine $l) => $sum->plus($l->debit)->minus($l->credit), BigDecimal::zero())->toScale(2));
}

it('raises a demand for each installment charged, puts those whose day has come in the books, and the rest on their day', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly'], ['Admission Fee', '15000', 'annual']]);

    expect(demandsOf($b, $kavya))->toBe([
        'Admission Fee One-time: 15000.00 − 0.00 = 15000.00 open posted',
        'Tuition Fee Quarter 1: 12000.00 − 0.00 = 12000.00 open posted',
        'Tuition Fee Quarter 2: 12000.00 − 0.00 = 12000.00 open posted',
        'Tuition Fee Quarter 3: 12000.00 − 0.00 = 12000.00 open posted',
        'Tuition Fee Quarter 4: 12000.00 − 0.00 = 12000.00 open later',
    ]);
    $page = $b->get("/api/v1/fees/students/{$kavya}")->json('data');
    expect($page['dues'])->toBe(['amount' => '63000.00', 'adjusted' => '0.00', 'paid' => '0.00', 'outstanding' => '63000.00', 'overdue' => '51000.00']);
    expect(collect($b->get("/api/v1/fees/students?year={$this->setup['year']}&section={$this->sections['A']}")->json('data'))->pluck('outstanding')->all())->toBe(['63000.00']);

    // Raised today for earlier months: in the books today, as the student owes them; Admission Fee is 4120, tuition 4110.
    expect(feeJournal($this))->toBe([
        '07/12/2026 1410 15000.00 0.00, 4120 0.00 15000.00',
        '07/12/2026 1410 12000.00 0.00, 4110 0.00 12000.00',
        '07/12/2026 1410 12000.00 0.00, 4110 0.00 12000.00',
        '07/12/2026 1410 12000.00 0.00, 4110 0.00 12000.00',
    ]);
    $party = asChennaiAccountant($this, fn () => JournalLine::query()->whereNotNull('party_id')->distinct()->pluck('party_type')->all());
    expect($party)->toBe([(new Student)->getMorphClass()]);

    // Running again changes nothing.
    asChennaiAccountant($this, fn () => app(Demands::class)->syncYear(AcademicYear::query()->where('ulid', $this->setup['year'])->firstOrFail()));
    expect(asChennaiAccountant($this, fn () => FeeDemand::query()->count()))->toBe(5)->and(feeJournal($this))->toHaveCount(4);

    // On its day, the night's run puts Quarter 4 in the books, dated that day, by no one.
    $this->travelTo(now()->setDate(2027, 1, 2)->setTime(3, 0));
    expect(asNightlyRun($this, fn () => app(Demands::class)->accrueDue()))->toBe(1);
    expect(feeJournal($this)[4])->toBe('01/01/2027 1410 12000.00 0.00, 4110 0.00 12000.00');
    expect(asChennaiAccountant($this, fn () => JournalEntry::query()->latest('id')->first()->posted_by))->toBeNull();
    expect(receivable($this))->toBe('63000.00');
});

it('takes approved concessions off as adjustments, and reverses them when a concession ends', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly'], ['Admission Fee', '15000', 'annual']]);
    $tuition = $this->setup['heads']['Tuition Fee'];

    // 10% of tuition; later ₹800 off every head but deposits, which comes first and so changes the 10%.
    $b->post("/api/v1/fees/students/{$kavya}/concessions", ['type' => $this->types['Sibling concession'], 'head' => $tuition, 'mode' => 'percent', 'value' => '10', 'valid_from' => '2026-04-01', 'reason' => 'Elder sister in Class 7'])
        ->assertCreated()->assertJsonPath('concession.status', 'approved');
    expect(demandsOf($b, $kavya)[1])->toBe('Tuition Fee Quarter 1: 12000.00 − 1200.00 = 10800.00 open posted');
    $need = $b->post("/api/v1/fees/students/{$kavya}/concessions", ['type' => $this->types['Need-based concession'], 'mode' => 'fixed', 'value' => '800', 'valid_from' => '2026-04-01', 'reason' => 'Father lost his job'])
        ->assertCreated()->assertJsonPath('concession.status', 'approved')->json('concession.id');

    expect(demandsOf($b, $kavya))->toBe([
        'Admission Fee One-time: 15000.00 − 800.00 = 14200.00 open posted',
        'Tuition Fee Quarter 1: 12000.00 − 1920.00 = 10080.00 open posted',
        'Tuition Fee Quarter 2: 12000.00 − 1920.00 = 10080.00 open posted',
        'Tuition Fee Quarter 3: 12000.00 − 1920.00 = 10080.00 open posted',
        'Tuition Fee Quarter 4: 12000.00 − 1920.00 = 10080.00 open later',
    ]);
    // The 10% of ₹12,000 is reversed and taken again on what the ₹800 leaves: ₹1,120.
    $q1 = collect($b->get("/api/v1/fees/students/{$kavya}")->json('data.demands'))->firstWhere('label', 'Quarter 1');
    expect(collect($q1['adjustments'])->map(fn ($a) => trim("{$a['kind']} {$a['amount']} {$a['concession']}"))->all())->toBe([
        'concession 1200.00 Sibling concession', 'reversal 1200.00', 'concession 800.00 Need-based concession', 'concession 1120.00 Sibling concession',
    ]);
    expect($q1['adjustments'][1]['reverses'])->toBe($q1['adjustments'][0]['id']);

    // In the books on accrued demands: Dr Fee Concessions 4910, Cr Fees Receivable; a reversal the other way round.
    $concessions = collect(feeJournal($this))->filter(fn ($e) => str_contains($e, '4910'))->values()->all();
    expect($concessions)->toBe([
        ...array_fill(0, 3, '07/12/2026 4910 1200.00 0.00, 1410 0.00 1200.00'),
        '07/12/2026 4910 800.00 0.00, 1410 0.00 800.00',
        ...array_merge(...array_fill(0, 3, [
            '07/12/2026 4910 0.00 1200.00, 1410 1200.00 0.00',
            '07/12/2026 4910 800.00 0.00, 1410 0.00 800.00',
            '07/12/2026 4910 1120.00 0.00, 1410 0.00 1120.00',
        ])),
    ]);
    expect(feeJournal($this))->toHaveCount(17)->and(receivable($this))->toBe('44440.00');

    // Ended after December: Quarter 4 loses the ₹800, and the 10% goes back to ₹1,200.
    $b->post("/api/v1/fees/concessions/{$need}/end", ['ended_on' => '2026-12-31', 'reason' => 'Father found work'])->assertOk();
    $q4 = collect($b->get("/api/v1/fees/students/{$kavya}")->json('data.demands'))->firstWhere('label', 'Quarter 4');
    expect($q4['adjusted'])->toBe('1200.00')
        ->and(collect($q4['adjustments'])->map(fn ($a) => "{$a['kind']} {$a['amount']}")->all())
        ->toBe(['concession 1200.00', 'reversal 1200.00', 'concession 800.00', 'concession 1120.00', 'reversal 800.00', 'reversal 1120.00', 'concession 1200.00']);
    // Quarter 4 has not accrued: nothing more in the books, and Quarter 1 keeps its ₹800.
    expect(feeJournal($this))->toHaveCount(17)->and(demandsOf($b, $kavya)[1])->toBe('Tuition Fee Quarter 1: 12000.00 − 1920.00 = 10080.00 open posted');
});

it('cancels a demand no longer charged and reverses what it put in the books, and keeps one with money on it', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly'], ['Transport Fee', '8000', 'quarterly']]);
    $transport = $this->setup['heads']['Transport Fee'];
    $options = "/api/v1/fees/students/{$kavya}/options";

    $b->put($options, ['head' => $transport, 'starts_on' => '2026-04-01'])->assertOk();
    expect(collect(demandsOf($b, $kavya))->filter(fn ($d) => str_starts_with($d, 'Transport'))->values()->all())->toBe([
        'Transport Fee Quarter 1: 2000.00 − 0.00 = 2000.00 open posted',
        'Transport Fee Quarter 2: 2000.00 − 0.00 = 2000.00 open posted',
        'Transport Fee Quarter 3: 2000.00 − 0.00 = 2000.00 open posted',
        'Transport Fee Quarter 4: 2000.00 − 0.00 = 2000.00 open later',
    ]);

    // Something was paid on Quarter 1 (receipts come in part C).
    asChennaiAccountant($this, fn () => FeeDemand::query()->where('label', 'Quarter 1')->whereHas('head', fn ($q) => $q->where('name', 'Transport Fee'))->firstOrFail()
        ->forceFill(['paid_amount' => '500.00', 'status' => 'part_paid'])->save());

    // Taken only from October: Quarters 1 and 2 are no longer charged.
    $b->put($options, ['head' => $transport, 'starts_on' => '2026-10-01'])->assertOk();
    expect(collect(demandsOf($b, $kavya))->filter(fn ($d) => str_starts_with($d, 'Transport'))->values()->all())->toBe([
        'Transport Fee Quarter 1: 2000.00 − 0.00 = 1500.00 part_paid posted',
        'Transport Fee Quarter 2: 2000.00 − 0.00 = 2000.00 cancelled posted',
        'Transport Fee Quarter 3: 2000.00 − 0.00 = 2000.00 open posted',
        'Transport Fee Quarter 4: 2000.00 − 0.00 = 2000.00 open later',
    ]);
    $q2 = collect($b->get("/api/v1/fees/students/{$kavya}")->json('data.demands'))->first(fn ($d) => $d['label'] === 'Quarter 2' && $d['head']['name'] === 'Transport Fee');
    expect($q2['cancel_reason'])->toBe('No longer charged: the student\'s fee plans changed.')->and($q2['overdue'])->toBeFalse();
    // Its accrual reversed today: Transport Fee is 4130.
    expect(collect(feeJournal($this))->last())->toBe('07/12/2026 1410 0.00 2000.00, 4130 2000.00 0.00');
    expect($b->get("/api/v1/fees/students/{$kavya}")->json('data.dues.amount'))->toBe('54000.00');
});

it('accrues nothing on cash basis, and waits while the books cannot take the entry', function () {
    $b = $this->browser;
    asChennaiAccountant($this, fn () => LegalEntity::query()->firstOrFail()->forceFill(['accounting_basis' => AccountingBasis::Cash])->save());
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);

    expect(demandsOf($b, $kavya))->toBe([
        'Tuition Fee Quarter 1: 12000.00 − 0.00 = 12000.00 open none',
        'Tuition Fee Quarter 2: 12000.00 − 0.00 = 12000.00 open none',
        'Tuition Fee Quarter 3: 12000.00 − 0.00 = 12000.00 open none',
        'Tuition Fee Quarter 4: 12000.00 − 0.00 = 12000.00 open later',
    ])->and(feeJournal($this))->toBe([]);

    // With no basis chosen, Quarter 4 waits on its day, and goes in, dated that day, once there is one.
    asChennaiAccountant($this, fn () => LegalEntity::query()->firstOrFail()->forceFill(['accounting_basis' => null])->save());
    $this->travelTo(now()->setDate(2027, 1, 2)->setTime(3, 0));
    $b = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    expect(asNightlyRun($this, fn () => app(Demands::class)->accrueDue()))->toBe(0)
        ->and(demandsOf($b, $kavya)[3])->toBe('Tuition Fee Quarter 4: 12000.00 − 0.00 = 12000.00 open waiting');
    asChennaiAccountant($this, fn () => LegalEntity::query()->firstOrFail()->forceFill(['accounting_basis' => AccountingBasis::Accrual])->save());
    expect(asNightlyRun($this, fn () => app(Demands::class)->accrueDue()))->toBe(1)
        ->and(feeJournal($this))->toBe(['01/01/2027 1410 12000.00 0.00, 4110 0.00 12000.00']);
});

it('keeps demands and adjustments final in the database', function () {
    $b = $this->browser;
    admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);

    asChennaiAccountant($this, function () {
        $demand = FeeDemand::query()->orderBy('id')->firstOrFail();
        $row = collect($demand->getAttributes())->except(['id', 'ulid', 'accrued_at', 'accrual_entry_id', 'created_at', 'updated_at'])->all();
        foreach ([
            'demand_starts_open' => fn () => DB::table('fee_demands')->insert([...$row, 'ulid' => (string) str()->ulid(), 'source_id' => 999999, 'status' => 'paid']),
            'demand_final' => fn () => DB::table('fee_demands')->where('id', $demand->id)->update(['amount' => '11000.00']),
            'demand_accrued' => fn () => DB::table('fee_demands')->where('id', $demand->id)->update(['accrued_at' => null, 'accrual_entry_id' => null]),
            'fee_demands_source_unique' => fn () => DB::table('fee_demands')->insert([...$row, 'ulid' => (string) str()->ulid(), 'status' => 'open', 'adjusted_amount' => 0, 'paid_amount' => 0]),
            'fee_demands_amounts_check' => fn () => DB::table('fee_demands')->where('id', $demand->id)->update(['paid_amount' => '12000.01']),
            'permission denied' => fn () => DB::table('fee_demands')->where('id', $demand->id)->delete(),
        ] as $why => $refused) {
            expect(fn () => DB::transaction($refused))->toThrow(QueryException::class, $why);
        }

        // Cancelled only while nothing is paid on it, and then final.
        DB::table('fee_demands')->where('id', $demand->id)->update(['paid_amount' => '100.00', 'status' => 'part_paid']);
        expect(fn () => DB::transaction(fn () => DB::table('fee_demands')->where('id', $demand->id)->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => 'Wrong'])))
            ->toThrow(QueryException::class, 'demand_paid');
        $other = FeeDemand::query()->orderByDesc('id')->firstOrFail();
        DB::table('fee_demands')->where('id', $other->id)->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => 'Wrong']);
        expect(fn () => DB::transaction(fn () => DB::table('fee_demands')->where('id', $other->id)->update(['status' => 'open', 'cancelled_at' => null, 'cancel_reason' => null])))
            ->toThrow(QueryException::class, 'demand_cancelled');

        $adjustment = DemandAdjustment::query()->create(['fee_demand_id' => $demand->id, 'kind' => 'waiver', 'amount' => '500.00', 'reason' => 'Flood relief']);
        foreach ([
            'adjustment_final' => fn () => DB::table('demand_adjustments')->where('id', $adjustment->id)->update(['amount' => '400.00']),
            'adjustment_reversal' => fn () => DB::table('demand_adjustments')->insert(['organization_id' => $demand->organization_id, 'school_id' => $demand->school_id, 'ulid' => (string) str()->ulid(),
                'fee_demand_id' => $demand->id, 'kind' => 'reversal', 'amount' => '400.00', 'reverses_id' => $adjustment->id, 'reason' => 'Wrong', 'created_at' => now()]),
            'demand_adjustments_reversal_check' => fn () => DB::table('demand_adjustments')->insert(['organization_id' => $demand->organization_id, 'school_id' => $demand->school_id, 'ulid' => (string) str()->ulid(),
                'fee_demand_id' => $demand->id, 'kind' => 'concession', 'amount' => '400.00', 'reason' => 'No concession named', 'created_at' => now()]),
            'permission denied' => fn () => DB::table('demand_adjustments')->where('id', $adjustment->id)->delete(),
        ] as $why => $refused) {
            expect(fn () => DB::transaction($refused))->toThrow(QueryException::class, $why);
        }
    });
});
