<?php

use App\Modules\Fees\Models\StudentFeeOption;
use App\Modules\Fees\Models\StudentFeePlan;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\Students\Models\Student;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\Browser;
use Tests\TestCase;

/*
| Each student's fees (decision 113, Phase 4a M2 part C): approved structures assigned to the
| students they apply to, pro-rata from the month a student joins, moved forward when a student
| changes section, leaves, or a revision is approved; optional fee heads taken and left.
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

function asChennaiAccountant(TestCase $t, Closure $work): mixed
{
    return (fn () => app(Tenancy::class)->run(TenantContext::school($this->chennai->organization_id, $this->chennai->id, userId: $this->priya->id), $work))->call($t);
}

/** Admits a student to a section of Class 9; answers the enrollment's ID. */
function admitTo(Browser $b, string $section, string $name, string $on): string
{
    $student = $b->post('/api/v1/students', ['section' => $section, 'admission_date' => $on, 'full_name' => $name, 'date_of_birth' => '2011-05-14', 'gender' => 'female'])
        ->assertCreated()->json('data.id');

    return $b->get("/api/v1/students/{$student}")->json('data.enrollments.0.id');
}

/** An approved structure with its heads: [head, amount for the year, schedule]. */
function approvedStructure(TestCase $t, string $name, array $more, array $heads): string
{
    $b = $t->browser;
    $id = $b->post('/api/v1/fees/structures', structureBody($t->setup, $name, ['9'], $more))->assertCreated()->json('data.id');
    foreach ($heads as [$head, $amount, $schedule]) {
        $b->post("/api/v1/fees/structures/{$id}/heads", ['head' => $t->setup['heads'][$head], 'amount' => $amount, 'schedule' => $schedule, 'due_day' => 10])->assertOk();
    }
    approveStructure($t, $b, $id);

    return $id;
}

/** A student's installments as "head label: charged (reason)". */
function feeLines(Browser $b, string $enrollment): array
{
    return collect($b->get("/api/v1/fees/students/{$enrollment}")->assertOk()->json('data.lines'))
        ->map(fn ($l) => "{$l['head']['name']} {$l['label']}: {$l['charged']}".($l['reason'] === 'charged' ? '' : " ({$l['reason']})"))->all();
}

it('assigns an approved structure to the students it applies to, pro-rata from the month a student joins', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    $farhan = admitTo($b, $this->sections['A'], 'Mohammed Farhan', '2026-08-16');
    $tamil = admitTo($b, $this->sections['B'], 'Lakshmi Prabhu', '2026-04-01');
    // Nothing yet: no structure is approved.
    $b->get("/api/v1/fees/students/{$kavya}")->assertOk()->assertJsonPath('data.plans', [])->assertJsonPath('data.total', '0.00');

    approvedStructure($this, 'Class 9 English medium', ['mediums' => ['en']], [['Tuition Fee', '48000', 'quarterly'], ['Admission Fee', '15000', 'annual']]);

    // Document 10, worked example 2: tuition from August, 8 of 12 months; the admission fee in full.
    expect(feeLines($b, $farhan))->toBe([
        'Admission Fee One-time: 15000.00',
        'Tuition Fee Quarter 1: 0.00 (before_joining)',
        'Tuition Fee Quarter 2: 8000.00 (pro_rata)',
        'Tuition Fee Quarter 3: 12000.00',
        'Tuition Fee Quarter 4: 12000.00',
    ]);
    $b->get("/api/v1/fees/students/{$farhan}")->assertJsonPath('data.total', '47000.00')->assertJsonPath('data.plans.0.basis', 'joined')
        ->assertJsonPath('data.plans.0.starts_on', '2026-08-16')->assertJsonPath('data.lines.2.months', [2, 3]);
    $b->get("/api/v1/fees/students/{$kavya}")->assertJsonPath('data.total', '63000.00');
    // Tamil medium is not under it.
    $b->get("/api/v1/fees/students/{$tamil}")->assertJsonPath('data.plans', []);

    // A student admitted after approval has their plan at once: December of Quarter 3, then Quarter 4.
    $divya = admitTo($b, $this->sections['A'], 'Divya Raghavan', '2026-12-01');
    expect(feeLines($b, $divya))->toContain('Tuition Fee Quarter 3: 4000.00 (pro_rata)', 'Tuition Fee Quarter 4: 12000.00');
    $b->get("/api/v1/fees/students/{$divya}")->assertJsonPath('data.total', '31000.00')->assertJsonPath('data.is_new', true);
    // Admitted in 2021 and entered now, when the school starts on Vidyamesh: a continuing student.
    $senthil = admitTo($b, $this->sections['A'], 'Senthil Kumar', '2021-06-10');
    $b->get("/api/v1/fees/students/{$senthil}")->assertJsonPath('data.is_new', false)->assertJsonPath('data.joined_on', '2026-04-01');

    // The section's list: each student with their structures and total.
    $list = $b->get("/api/v1/fees/students?year={$this->setup['year']}&section={$this->sections['A']}")->assertOk();
    expect(collect($list->json('data'))->mapWithKeys(fn ($r) => [$r['student']['name'] => $r['total']])->all())
        ->toBe(['Divya Raghavan' => '31000.00', 'Kavya Murugan' => '63000.00', 'Mohammed Farhan' => '47000.00', 'Senthil Kumar' => '63000.00']);
    expect($list->json('data.0.structures'))->toBe(['Class 9 English medium']);
});

it('moves a student\'s fees forward when they change section, leave, lose RTE status or a revision is approved', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    $farhan = admitTo($b, $this->sections['A'], 'Mohammed Farhan', '2026-08-16');
    $english = approvedStructure($this, 'Class 9 English medium', ['mediums' => ['en'], 'rte' => 'none'], [['Tuition Fee', '48000', 'quarterly'], ['Admission Fee', '15000', 'annual']]);
    approvedStructure($this, 'Class 9 Tamil medium', ['mediums' => ['ta'], 'rte' => 'none'], [['Tuition Fee', '40000', 'quarterly']]);

    // To Tamil medium from 1 October: Quarters 1 and 2 stay under English medium, 3 and 4 move.
    $b->post("/api/v1/students/enrollments/{$kavya}/move", ['section' => $this->sections['B'], 'effective_on' => '2026-10-01', 'reason' => 'Parents asked for Tamil medium'])->assertOk();
    $page = $b->get("/api/v1/fees/students/{$kavya}")->assertOk();
    expect(collect($page->json('data.plans'))->map(fn ($p) => [$p['structure']['name'], $p['basis'], $p['starts_on'], $p['ends_on']])->all())->toBe([
        ['Class 9 English medium', 'joined', '2026-04-01', '2026-09-30'],
        ['Class 9 Tamil medium', 'moved', '2026-10-01', null],
    ]);
    expect(feeLines($b, $kavya))->toBe([
        'Admission Fee One-time: 15000.00',
        'Tuition Fee Quarter 1: 12000.00',
        'Tuition Fee Quarter 1: 0.00 (before_plan)',
        'Tuition Fee Quarter 2: 12000.00',
        'Tuition Fee Quarter 2: 0.00 (before_plan)',
        'Tuition Fee Quarter 3: 0.00 (after_plan)',
        'Tuition Fee Quarter 3: 10000.00',
        'Tuition Fee Quarter 4: 0.00 (after_plan)',
        'Tuition Fee Quarter 4: 10000.00',
    ]);
    expect($page->json('data.total'))->toBe('59000.00');

    // She leaves on 30 November: nothing that accrues after it.
    $student = asChennaiAccountant($this, fn () => Student::query()->where('full_name', 'Kavya Murugan')->value('ulid'));
    $b->post("/api/v1/students/{$student}/leave", ['status' => 'withdrawn', 'effective_on' => '2026-11-30', 'reason' => 'Moving to Delhi'])->assertOk();
    $b->get("/api/v1/fees/students/{$kavya}")->assertJsonPath('data.plans.1.ends_on', '2026-11-30')->assertJsonPath('data.total', '49000.00');

    // A revision approved today (7 December) raises Quarter 4: Farhan pays it from today; Quarter 3 stays.
    $revision = $b->post("/api/v1/fees/structures/{$english}/revise", ['name' => 'Class 9 English medium (revised)'])->assertCreated();
    $q4 = collect($revision->json('data.heads'))->firstWhere('head.name', 'Tuition Fee')['items'][3];
    $b->put("/api/v1/fees/structures/{$revision->json('data.id')}/items/{$q4['id']}", [...collect($q4)->only(['label', 'period_start', 'period_end', 'due_on'])->all(), 'amount' => '13000'])->assertOk();
    approveStructure($this, $b, $revision->json('data.id'));
    $page = $b->get("/api/v1/fees/students/{$farhan}");
    expect(collect($page->json('data.plans'))->map(fn ($p) => [$p['structure']['name'], $p['basis'], $p['starts_on'], $p['ends_on']])->all())->toBe([
        ['Class 9 English medium', 'joined', '2026-08-16', '2026-12-06'],
        ['Class 9 English medium (revised)', 'moved', '2026-12-07', null],
    ]);
    expect($page->json('data.total'))->toBe('48000.00');
    // Kavya had left: the revision does not reach her.
    $b->get("/api/v1/fees/students/{$kavya}")->assertJsonPath('data.total', '49000.00');

    // Found to be an RTE admission: from today she is under neither structure.
    asChennaiAccountant($this, fn () => Student::query()->where('full_name', 'Mohammed Farhan')->firstOrFail()->forceFill(['is_rte' => true])->save());
    $b->get("/api/v1/fees/students/{$farhan}")->assertJsonPath('data.plans.1.ends_on', '2026-12-06')->assertJsonPath('data.total', '35000.00');
});

it('charges nothing under a structure the student was moved out of on their first day', function () {
    $b = $this->browser;
    approvedStructure($this, 'Class 9 English medium', ['mediums' => ['en']], [['Tuition Fee', '48000', 'quarterly'], ['Admission Fee', '15000', 'annual']]);
    approvedStructure($this, 'Class 9 Tamil medium', ['mediums' => ['ta']], [['Tuition Fee', '40000', 'quarterly'], ['Admission Fee', '12000', 'annual']]);
    $ravi = admitTo($b, $this->sections['A'], 'Ravi Shankar', '2026-08-16');
    // Entered in the wrong section, corrected the same day.
    $b->post("/api/v1/students/enrollments/{$ravi}/move", ['section' => $this->sections['B'], 'effective_on' => '2026-08-16', 'reason' => 'Admitted to Tamil medium'])->assertOk();

    $page = $b->get("/api/v1/fees/students/{$ravi}")->assertOk();
    expect(collect($page->json('data.plans'))->map(fn ($p) => [$p['structure']['name'], $p['basis'], $p['starts_on'], $p['void']])->all())->toBe([
        ['Class 9 English medium', 'joined', '2026-08-16', true],
        ['Class 9 Tamil medium', 'joined', '2026-08-16', false],
    ]);
    // Tamil medium in full, pro-rata as if admitted to it: 12,000 + 20,000 × 2 / 3 + 10,000 + 10,000.
    expect($page->json('data.total'))->toBe('38667.00');
});

it('charges an optional fee head only while the student takes it', function () {
    $b = $this->browser;
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly'], ['Transport Fee', '8000', 'quarterly']]);
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    $transport = $this->setup['heads']['Transport Fee'];

    $page = $b->get("/api/v1/fees/students/{$kavya}")->assertJsonPath('data.total', '48000.00');
    expect($page->json('data.options'))->toBe([['head' => ['id' => $transport, 'name' => 'Transport Fee'], 'taken' => false, 'starts_on' => null, 'ends_on' => null]]);
    expect(collect($page->json('data.lines'))->where('head.name', 'Transport Fee')->pluck('reason')->unique()->all())->toBe(['not_taken']);

    $options = "/api/v1/fees/students/{$kavya}/options";
    $b->put($options, ['head' => $transport, 'starts_on' => '2026-04-01'])->assertOk()->assertJsonPath('data.total', '56000.00')->assertJsonPath('data.options.0.taken', true);
    // From October, and left at the end of December: Quarter 3 only.
    $b->put($options, ['head' => $transport, 'starts_on' => '2026-10-01', 'ends_on' => '2026-12-31'])->assertOk()->assertJsonPath('data.total', '50000.00');

    $b->put($options, ['head' => $this->setup['heads']['Tuition Fee'], 'starts_on' => '2026-04-01'])->assertStatus(422)->assertJsonValidationErrors('head');
    $b->put($options, ['head' => $transport, 'starts_on' => '2027-04-01'])->assertStatus(422)->assertJsonValidationErrors('starts_on');
    $b->put($options, ['head' => $transport, 'starts_on' => '2026-10-01', 'ends_on' => '2026-09-01'])->assertStatus(422)->assertJsonValidationErrors('ends_on');
    expect(asChennaiAccountant($this, fn () => StudentFeeOption::query()->count()))->toBe(1);

    // A head whose students' fees depend on it keeps its optional and part-year settings.
    $row = collect($b->get('/api/v1/fees/heads')->json('data.heads'))->firstWhere('name', 'Transport Fee');
    $b->put("/api/v1/fees/heads/{$transport}", ['name' => 'Transport Fee', 'group' => $row['group'], 'kind' => 'recurring', 'legal_entity' => $row['legal_entity']['id'],
        'bank_account' => $row['bank_account']['id'], 'account' => $row['account']['id'], 'is_optional' => false, 'is_pro_rated' => true, 'allocation_priority' => 70])
        ->assertStatus(422)->assertJsonValidationErrors('is_optional');

    // The cashier sees the student's fees but cannot change them; with Fees off, it is closed.
    $cashier = $this->makeUser('Selvi Arumugam', '9840077777');
    $this->grant($cashier, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($cashier, $this->chennai, ['cashier']);
    $selvi = $this->signIn(self::HOST_CHENNAI, '9840077777');
    $selvi->get("/api/v1/fees/students/{$kavya}")->assertOk()->assertJsonPath('data.total', '50000.00');
    $selvi->put($options, ['head' => $transport, 'starts_on' => '2026-04-01'])->assertForbidden();
    $this->switchModule($this->chennai, 'fees', false);
    $b->get("/api/v1/fees/students/{$kavya}")->assertStatus(403)->assertJsonPath('code', 'module_off');
});

it('keeps plans final in the database, and catches up at night with what changed while Fees was off', function () {
    $b = $this->browser;
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    $draft = $b->post('/api/v1/fees/structures', structureBody($this->setup, 'Class 9 draft', ['10']))->assertCreated()->json('data.id');
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');

    asChennaiAccountant($this, function () use ($draft) {
        $plan = StudentFeePlan::query()->firstOrFail();
        foreach ([
            fn () => DB::table('student_fee_plans')->where('id', $plan->id)->update(['starts_on' => '2026-05-01']),
            fn () => DB::table('student_fee_plans')->where('id', $plan->id)->delete(),
            fn () => DB::table('student_fee_plans')->insert([...collect($plan->getAttributes())->only(['organization_id', 'school_id', 'student_enrollment_id', 'basis', 'starts_on'])->all(),
                'ulid' => (string) str()->ulid(), 'fee_structure_id' => DB::table('fee_structures')->where('ulid', $draft)->value('id')]),
            fn () => DB::table('student_fee_options')->insert([...collect($plan->getAttributes())->only(['organization_id', 'school_id', 'student_enrollment_id'])->all(),
                'ulid' => (string) str()->ulid(), 'fee_head_id' => DB::table('fee_heads')->where('name', 'Tuition Fee')->value('id'), 'starts_on' => '2026-04-01']),
        ] as $refused) {
            expect(fn () => DB::transaction($refused))->toThrow(QueryException::class);
        }
        $plan->forceFill(['ends_on' => '2026-09-30'])->save();
        expect(fn () => $plan->forceFill(['ends_on' => '2026-10-31'])->save())->toThrow(QueryException::class, 'fee_plan_final');
    });

    // Admitted while Fees was off: no plan until the night's run.
    $this->switchModule($this->chennai, 'fees', false);
    $late = admitTo($b, $this->sections['A'], 'Nila Selvam', '2026-11-02');
    $this->switchModule($this->chennai, 'fees');
    $b->get("/api/v1/fees/students/{$late}")->assertJsonPath('data.plans', []);
    Artisan::call('fees:plans');
    $b->get("/api/v1/fees/students/{$late}")->assertJsonPath('data.plans.0.basis', 'joined')->assertJsonPath('data.total', '20000.00');
    // A second run changes nothing.
    $count = fn () => asChennaiAccountant($this, fn () => StudentFeePlan::query()->count());
    $before = $count();
    Artisan::call('fees:plans');
    expect($count())->toBe($before);
    $b->get("/api/v1/fees/students/{$kavya}")->assertOk();
});
