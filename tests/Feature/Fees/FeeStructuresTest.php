<?php

use App\Modules\Books\Actions\SetUpBooks;
use App\Modules\Fees\Actions\AddUsualFeeHeads;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Structures\Applicability;
use App\Modules\Fees\Support\UsualFeeHeads;
use App\Modules\SchoolSetup\Enums\AccountingBasis;
use App\Modules\SchoolSetup\Enums\BankAccountType;
use App\Modules\SchoolSetup\Enums\LegalEntityKind;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\SchoolSetup\Models\Stream;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Browser;
use Tests\TestCase;

/*
| Fee structures and installments (decision 112, Phase 4a M2 part B): a year's structure for the
| students it applies to, each fee head split into installments, approved by the Principal and
| then final; changes through a revision; copies into another year.
*/

beforeEach(function () {
    $this->seedPeople();
    $this->travelTo(now()->setDate(2026, 12, 7)->setTime(10, 0));
    $this->giveRoles($this->priya, $this->chennai, ['accountant', 'school_admin']);
    $this->switchModule($this->chennai, 'fees');
    $this->browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $this->setup = structuresSetup($this, $this->browser);
});

/** 2026-27 in three terms, 2027-28 planned, Classes 9 to 12 (Class 9 in English and Tamil medium), a Science stream, and the usual fee heads of the trust. */
function structuresSetup(TestCase $t, Browser $browser): array
{
    $terms = [
        ['name' => 'Term 1', 'starts_on' => '2026-04-01', 'ends_on' => '2026-08-31'],
        ['name' => 'Term 2', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-31'],
        ['name' => 'Term 3', 'starts_on' => '2027-01-01', 'ends_on' => '2027-03-31'],
    ];
    $year = $browser->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31', 'terms' => $terms])->assertCreated()->json('data.id');
    $browser->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    $next = $browser->post('/api/v1/academic-years', ['name' => '2027-28', 'starts_on' => '2027-04-01', 'ends_on' => '2028-03-31', 'terms' => []])->assertCreated()->json('data.id');
    $browser->post('/api/v1/structure/classes/presets', ['from' => '9', 'to' => '12'])->assertCreated();
    $classes = collect($browser->get('/api/v1/structure/classes')->json('data'))->pluck('id', 'code');
    // Class 9 in English and Tamil medium: the mediums a structure can name.
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $classes['9'], 'names' => ['A'], 'medium' => 'en'])->assertCreated();
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $classes['9'], 'names' => ['B'], 'medium' => 'ta'])->assertCreated();

    return (function () use ($year, $next, $classes) {
        return app(Tenancy::class)->run(TenantContext::school($this->chennai->organization_id, $this->chennai->id, userId: $this->priya->id), function () use ($year, $next, $classes) {
            $entity = LegalEntity::query()->create(['name' => 'Sri Vidya Educational Trust', 'kind' => LegalEntityKind::Trust, 'accounting_basis' => AccountingBasis::Accrual])->refresh();
            $bank = new BankAccount(['legal_entity_id' => $entity->id, 'bank_name' => 'State Bank of India', 'branch' => 'T. Nagar', 'ifsc' => 'SBIN0001234', 'account_type' => BankAccountType::Current]);
            $bank->setNumber('30214567890');
            $bank->save();
            app(SetUpBooks::class)->run($entity);
            app(AddUsualFeeHeads::class)->add($entity->ulid, $bank->ulid, array_keys(UsualFeeHeads::all()));
            $science = Stream::query()->create(['name' => 'Science', 'code' => 'SCI']);

            return ['year' => $year, 'next' => $next, 'classes' => $classes->all(), 'science' => $science->ulid, 'heads' => FeeHead::query()->pluck('ulid', 'name')->all()];
        });
    })->call($t);
}

/** @param  list<string>  $classes  codes */
function structureBody(array $setup, string $name, array $classes, array $more = []): array
{
    return ['academic_year' => $setup['year'], 'name' => $name, 'applies_to' => [
        'classes' => array_map(fn ($c) => $setup['classes'][$c], $classes), 'streams' => [], 'mediums' => [], 'admission' => 'all', 'rte' => 'all', ...$more,
    ]];
}

function structurePrincipal(TestCase $t): Browser
{
    return (function () {
        if (! isset($this->principal)) {
            $this->principal = $this->makeUser('Meenakshi Sundaram', '9840066666');
            $this->grant($this->principal, MemberType::Staff, school: $this->chennai);
            $this->giveRoles($this->principal, $this->chennai, ['principal']);
        }

        return $this->signIn(self::HOST_CHENNAI, '9840066666');
    })->call($t);
}

/** Asks for approval and has the Principal approve it. */
function approveStructure(TestCase $t, Browser $accountant, string $structure): void
{
    $accountant->post("/api/v1/fees/structures/{$structure}/approval")->assertOk()->assertJsonPath('data.status', 'waiting');
    $principal = structurePrincipal($t);
    $request = collect($principal->get('/api/v1/approvals?box=waiting')->json('data'))->last();
    $principal->post("/api/v1/approvals/{$request['id']}/approve")->assertOk();
}

it('splits each fee head into installments: by term, by month with the remainder last, and once for a one-time head', function () {
    $b = $this->browser;
    $s = $this->setup;
    $id = $b->post('/api/v1/fees/structures', structureBody($s, 'Classes 9 and 10', ['9', '10']))->assertCreated()
        ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.applies_to.classes.1.name', 'Class 10')->json('data.id');
    $add = fn (string $head, string $amount, string $schedule, int $day = 10) => $b->post("/api/v1/fees/structures/{$id}/heads", ['head' => $s['heads'][$head], 'amount' => $amount, 'schedule' => $schedule, 'due_day' => $day]);

    $tuition = $add('Tuition Fee', '45000', 'terms')->assertOk()->json('data.heads.0');
    expect($tuition['total'])->toBe('45000.00')
        ->and(collect($tuition['items'])->map(fn ($i) => [$i['label'], $i['period_start'], $i['period_end'], $i['due_on'], $i['amount']])->all())->toBe([
            ['Term 1', '2026-04-01', '2026-08-31', '2026-04-10', '15000.00'],
            ['Term 2', '2026-09-01', '2026-12-31', '2026-09-10', '15000.00'],
            ['Term 3', '2027-01-01', '2027-03-31', '2027-01-10', '15000.00'],
        ]);

    // 2,500 by month: ₹208 for eleven months and ₹212 in March.
    $computer = collect($add('Computer Fee', '2500', 'monthly', 5)->assertOk()->json('data.heads'))->firstWhere('head.name', 'Computer Fee');
    expect($computer['items'])->toHaveCount(12)
        ->and($computer['items'][0])->toMatchArray(['label' => 'Apr 2026', 'period_end' => '2026-04-30', 'due_on' => '2026-04-05', 'amount' => '208.00'])
        ->and($computer['items'][11])->toMatchArray(['label' => 'Mar 2027', 'amount' => '212.00']);
    $exam = collect($add('Examination Fee', '1000.50', 'quarterly')->assertOk()->json('data.heads'))->firstWhere('head.name', 'Examination Fee');
    expect(collect($exam['items'])->pluck('amount')->all())->toBe(['250.00', '250.00', '250.00', '250.50'])
        ->and($exam['items'][3]['label'])->toBe('Quarter 4');

    // One-time heads and deposits once; fines never; a head once per structure.
    $add('Caution Deposit', '10000', 'terms')->assertStatus(422)->assertJsonValidationErrors(['schedule' => __('fees.once_only', ['name' => 'Caution Deposit'])]);
    $page = $add('Admission Fee', '5000', 'annual', 15)->assertOk();
    expect(collect($page->json('data.heads'))->firstWhere('head.name', 'Admission Fee')['items'])->toBe([['id' => collect($page->json('data.heads'))->firstWhere('head.name', 'Admission Fee')['items'][0]['id'],
        'label' => 'One-time', 'period_start' => '2026-04-01', 'period_end' => '2027-03-31', 'due_on' => '2026-04-15', 'amount' => '5000.00']]);
    $add('Late Fee', '100', 'annual')->assertStatus(422)->assertJsonValidationErrors(['head' => __('fees.head_not_in_structures', ['name' => 'Late Fee'])]);
    $add('Tuition Fee', '100', 'annual')->assertStatus(422)->assertJsonValidationErrors(['head' => __('fees.head_already_in', ['name' => 'Tuition Fee'])]);
    $add('Term Fee', '0', 'annual')->assertStatus(422)->assertJsonValidationErrors(['amount' => __('fees.amount_invalid')]);
    $add('Term Fee', '12.345', 'annual')->assertStatus(422)->assertJsonValidationErrors(['amount']);
    $add('Term Fee', '11', 'monthly')->assertStatus(422)->assertJsonValidationErrors(['amount' => __('fees.amount_too_small', ['count' => 12])]);
    $b->post("/api/v1/fees/structures/{$id}/heads", ['head' => $s['heads']['Term Fee'], 'amount' => '3000', 'schedule' => 'terms', 'due_day' => 31])->assertStatus(422)->assertJsonValidationErrors(['due_day']);

    // An optional head is counted apart.
    $page = $add('Activity Fee', '1200', 'annual')->assertOk();
    expect($page->json('data.total'))->toBe('53500.50')->and($page->json('data.optional_total'))->toBe('1200.00')
        ->and($page->json('data.heads_count'))->toBe(5)
        ->and(collect($page->json('data.heads'))->pluck('head.name')->all())->toBe(['Admission Fee', 'Tuition Fee', 'Examination Fee', 'Computer Fee', 'Activity Fee']);
    expect($b->get('/api/v1/fees/structures')->assertOk()->json('data.0'))->toMatchArray(['name' => 'Classes 9 and 10', 'total' => '53500.50', 'status' => 'draft']);
});

it('changes a draft\'s installments within the year, without overlaps, and takes heads out', function () {
    $b = $this->browser;
    $s = $this->setup;
    $id = $b->post('/api/v1/fees/structures', structureBody($s, 'Classes 9 and 10', ['9', '10']))->json('data.id');
    $items = $b->post("/api/v1/fees/structures/{$id}/heads", ['head' => $s['heads']['Tuition Fee'], 'amount' => '45000', 'schedule' => 'terms', 'due_day' => 10])->json('data.heads.0.items');
    $change = fn (int $n, array $with) => $b->put("/api/v1/fees/structures/{$id}/items/{$items[$n]['id']}", [...collect($items[$n])->except('id')->all(), ...$with]);

    $change(0, ['due_on' => '2026-09-01'])->assertStatus(422)->assertJsonValidationErrors(['due_on' => __('fees.due_after_period')]);
    $change(0, ['period_end' => '2026-03-31'])->assertStatus(422)->assertJsonValidationErrors(['period_end' => __('fees.period_end_before_start')]);
    $change(2, ['period_end' => '2027-04-30'])->assertStatus(422)->assertJsonValidationErrors(['period_start' => __('fees.period_outside_year', ['year' => '2026-27'])]);
    $change(0, ['due_on' => '2025-12-31'])->assertStatus(422)->assertJsonValidationErrors(['due_on' => __('fees.due_too_early', ['year' => '2026-27'])]);
    $change(1, ['period_start' => '2026-08-15'])->assertStatus(422)->assertJsonValidationErrors(['period_start' => __('fees.period_overlaps', ['label' => 'Term 1'])]);
    $page = $change(0, ['label' => 'First term', 'due_on' => '2026-03-20', 'amount' => '16000'])->assertOk();
    expect($page->json('data.heads.0.items.0'))->toMatchArray(['label' => 'First term', 'due_on' => '2026-03-20', 'amount' => '16000.00'])
        ->and($page->json('data.heads.0.total'))->toBe('46000.00');

    $b->delete("/api/v1/fees/structures/{$id}/items/{$items[2]['id']}")->assertOk();
    $b->delete("/api/v1/fees/structures/{$id}/items/{$items[1]['id']}")->assertOk();
    $b->delete("/api/v1/fees/structures/{$id}/items/{$items[0]['id']}")->assertStatus(422)->assertJsonValidationErrors(['item' => __('fees.last_installment')]);
    $b->delete("/api/v1/fees/structures/{$id}/heads/{$s['heads']['Tuition Fee']}")->assertOk()->assertJsonPath('data.heads', []);

    // Its name and students change while it is a draft; the year does not.
    $b->put("/api/v1/fees/structures/{$id}", ['name' => 'Class 9', 'applies_to' => ['classes' => [$s['classes']['9']], 'streams' => [], 'mediums' => ['ta'], 'admission' => 'new', 'rte' => 'none']])
        ->assertOk()->assertJsonPath('data.applies_to.mediums', ['ta'])->assertJsonPath('data.applies_to.admission', 'new');
    $b->put("/api/v1/fees/structures/{$id}", ['academic_year' => $s['next'], 'name' => 'Class 9', 'applies_to' => ['classes' => [$s['classes']['9']], 'streams' => [], 'mediums' => [], 'admission' => 'all', 'rte' => 'all']])
        ->assertStatus(422)->assertJsonValidationErrors(['academic_year']);
    $b->put("/api/v1/fees/structures/{$id}", ['name' => 'Class 9', 'applies_to' => ['classes' => [], 'streams' => [], 'mediums' => ['xx'], 'admission' => 'all', 'rte' => 'all']])
        ->assertStatus(422)->assertJsonValidationErrors(['applies_to.classes']);
    $b->put("/api/v1/fees/structures/{$id}", ['name' => 'Class 9', 'applies_to' => ['classes' => [$s['classes']['9']], 'streams' => [], 'mediums' => ['xx'], 'admission' => 'all', 'rte' => 'all']])
        ->assertStatus(422)->assertJsonValidationErrors(['applies_to.mediums' => __('fees.mediums_unknown')]);
    $b->post('/api/v1/fees/structures', structureBody($s, 'class 9', ['10']))->assertStatus(422)->assertJsonValidationErrors(['name' => __('fees.structure_name_taken', ['name' => 'class 9'])]);
});

it('is approved by the Principal and then final, even for the owner of the database; a rejected one stays a draft', function () {
    $b = $this->browser;
    $s = $this->setup;
    $id = $b->post('/api/v1/fees/structures', structureBody($s, 'Classes 9 and 10', ['9', '10']))->json('data.id');
    $b->post("/api/v1/fees/structures/{$id}/approval")->assertStatus(422)->assertJsonValidationErrors(['structure' => __('fees.structure_empty')]);
    $items = $b->post("/api/v1/fees/structures/{$id}/heads", ['head' => $s['heads']['Tuition Fee'], 'amount' => '45000', 'schedule' => 'terms', 'due_day' => 10])->json('data.heads.0.items');

    // Waiting: nothing changes; the Principal rejects it, and it is a draft again.
    $b->post("/api/v1/fees/structures/{$id}/approval")->assertOk()->assertJsonPath('data.status', 'waiting');
    $b->post("/api/v1/fees/structures/{$id}/heads", ['head' => $s['heads']['Term Fee'], 'amount' => '3000', 'schedule' => 'annual', 'due_day' => 10])
        ->assertStatus(422)->assertJsonValidationErrors(['structure' => __('fees.structure_waiting', ['name' => 'Classes 9 and 10'])]);
    $b->post("/api/v1/fees/structures/{$id}/archive")->assertStatus(422);
    $principal = structurePrincipal($this);
    $request = $principal->get('/api/v1/approvals?box=waiting')->json('data.0');
    expect($request['title'])->toBe(__('fees.approval_title', ['name' => 'Classes 9 and 10', 'year' => '2026-27']))
        ->and($principal->get("/api/v1/approvals/{$request['id']}")->json('data.payload'))->toMatchArray(['year' => '2026-27', 'classes' => 'Class 9, Class 10', 'heads' => 'Tuition Fee', 'amount' => '45000.00']);
    $b->post("/api/v1/approvals/{$request['id']}/approve")->assertStatus(422);
    $principal->post("/api/v1/approvals/{$request['id']}/reject", ['comment' => 'Term 3 should be due in December'])->assertOk();
    $b->put("/api/v1/fees/structures/{$id}/items/{$items[2]['id']}", [...collect($items[2])->except('id')->all(), 'due_on' => '2026-12-10'])->assertOk()->assertJsonPath('data.status', 'draft');

    approveStructure($this, $b, $id);
    $page = $b->get("/api/v1/fees/structures/{$id}")->assertOk();
    expect($page->json('data.status'))->toBe('approved')->and($page->json('data.approved_at'))->not->toBeNull();

    $b->put("/api/v1/fees/structures/{$id}/items/{$items[0]['id']}", [...collect($items[0])->except('id')->all(), 'amount' => '1'])
        ->assertStatus(422)->assertJsonValidationErrors(['structure' => __('fees.structure_approved', ['name' => 'Classes 9 and 10'])]);
    $b->post("/api/v1/fees/structures/{$id}/approval")->assertStatus(422);

    // The database keeps it so, for every role.
    $owner = DB::connection('owner');
    expect(fn () => $owner->table('fee_structure_items')->where('ulid', $items[0]['id'])->update(['amount' => 1]))->toThrow(QueryException::class, 'fee_structure_not_draft')
        ->and(fn () => $owner->table('fee_structure_items')->where('ulid', $items[0]['id'])->delete())->toThrow(QueryException::class, 'fee_structure_not_draft')
        ->and(fn () => $owner->table('fee_structures')->where('ulid', $id)->update(['name' => 'Changed']))->toThrow(QueryException::class, 'fee_structure_approved')
        ->and(fn () => $owner->table('fee_structures')->where('ulid', $id)->update(['status' => 'draft', 'approved_at' => null]))->toThrow(QueryException::class, 'fee_structure_approved')
        ->and(fn () => $this->inSchool($this->chennai, fn () => DB::table('fee_structures')->where('ulid', $id)->delete()))->toThrow(QueryException::class, 'permission denied');

    // Archived and brought back; its heads stay while it holds them.
    $b->post("/api/v1/fees/heads/{$s['heads']['Tuition Fee']}/archive")->assertStatus(422)
        ->assertJsonValidationErrors(['head' => __('fees.head_in_structure', ['name' => 'Tuition Fee', 'structure' => 'Classes 9 and 10'])]);
    $b->post("/api/v1/fees/structures/{$id}/archive")->assertOk()->assertJsonPath('data.archived', true);
    $b->post("/api/v1/fees/structures/{$id}/restore")->assertOk()->assertJsonPath('data.archived', false)->assertJsonPath('data.status', 'approved');

    $events = $owner->table('audit_logs')->where('event', 'like', 'fee_structure.%')->pluck('event')->all();
    expect($events)->toContain('fee_structure.created', 'fee_structure.updated');
});

it('never lets two approved structures charge one student the same head, and replaces a structure with its approved revision', function () {
    $b = $this->browser;
    $s = $this->setup;
    $make = function (string $name, array $classes, array $more = [], string $head = 'Tuition Fee') use ($b, $s) {
        $id = $b->post('/api/v1/fees/structures', structureBody($s, $name, $classes, $more))->assertCreated()->json('data.id');
        $b->post("/api/v1/fees/structures/{$id}/heads", ['head' => $s['heads'][$head], 'amount' => '45000', 'schedule' => 'terms', 'due_day' => 10])->assertOk();

        return $id;
    };
    $nine = $make('Classes 9 and 10', ['9', '10'], ['admission' => 'continuing']);
    approveStructure($this, $b, $nine);

    // Class 10 again, for every student: refused. New students only, or a head of its own: fine.
    $clash = $make('Class 10', ['10']);
    $b->post("/api/v1/fees/structures/{$clash}/approval")->assertStatus(422)
        ->assertJsonValidationErrors(['structure' => __('fees.structure_overlaps', ['other' => 'Classes 9 and 10', 'heads' => 'Tuition Fee'])]);
    $b->put("/api/v1/fees/structures/{$clash}", ['name' => 'Class 10 new admissions', 'applies_to' => ['classes' => [$s['classes']['10']], 'streams' => [], 'mediums' => [], 'admission' => 'new', 'rte' => 'all']])->assertOk();
    approveStructure($this, $b, $clash);
    approveStructure($this, $b, $make('Class 9 computers', ['9'], head: 'Computer Fee'));

    // A revision: a draft copy that replaces the structure when approved.
    $b->post("/api/v1/fees/structures/{$clash}/revise", ['name' => 'Class 10 new admissions (revised)'])->assertCreated();
    $b->post("/api/v1/fees/structures/{$nine}/revise", ['name' => 'Classes 9 and 10'])->assertStatus(422)->assertJsonValidationErrors(['name']);
    $revision = $b->post("/api/v1/fees/structures/{$nine}/revise", ['name' => 'Classes 9 and 10 (revised)'])->assertCreated()
        ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.replaces.name', 'Classes 9 and 10')->json('data');
    $b->post("/api/v1/fees/structures/{$nine}/revise", ['name' => 'Another'])->assertStatus(422)
        ->assertJsonValidationErrors(['structure' => __('fees.revision_exists', ['name' => 'Classes 9 and 10 (revised)'])]);
    $b->post("/api/v1/fees/structures/{$revision['id']}/revise", ['name' => 'Another'])->assertStatus(422)->assertJsonValidationErrors(['structure' => __('fees.revise_approved_only')]);
    $item = $revision['heads'][0]['items'][0];
    $b->put("/api/v1/fees/structures/{$revision['id']}/items/{$item['id']}", [...collect($item)->except('id')->all(), 'amount' => '16000'])->assertOk();
    expect($b->get("/api/v1/fees/structures/{$nine}")->json('data.replaced_by.name'))->toBe('Classes 9 and 10 (revised)');

    approveStructure($this, $b, $revision['id']);
    $list = collect($b->get('/api/v1/fees/structures')->json('data'))->keyBy('name');
    expect($list['Classes 9 and 10'])->toMatchArray(['status' => 'approved', 'archived' => true])
        ->and($list['Classes 9 and 10 (revised)'])->toMatchArray(['status' => 'approved', 'archived' => false, 'total' => '46000.00']);
    // The old one cannot come back beside its replacement.
    $b->post("/api/v1/fees/structures/{$nine}/restore")->assertStatus(422)
        ->assertJsonValidationErrors(['structure' => __('fees.structure_overlaps', ['other' => 'Classes 9 and 10 (revised)', 'heads' => 'Tuition Fee'])]);
});

it('copies a structure into the next year, moved by twelve months, leaving out archived heads', function () {
    $b = $this->browser;
    $s = $this->setup;
    $id = $b->post('/api/v1/fees/structures', structureBody($s, 'Classes 11 and 12 Science', ['11', '12'], ['streams' => [$s['science']]]))->json('data.id');
    $b->post("/api/v1/fees/structures/{$id}/heads", ['head' => $s['heads']['Tuition Fee'], 'amount' => '60000', 'schedule' => 'terms', 'due_day' => 10])->assertOk();
    approveStructure($this, $b, $id);

    $copy = $b->post("/api/v1/fees/structures/{$id}/copy", ['academic_year' => $s['next'], 'name' => 'Classes 11 and 12 Science'])->assertCreated();
    expect($copy->json('skipped'))->toBe([])
        ->and($copy->json('data'))->toMatchArray(['status' => 'draft', 'replaces' => null])
        ->and($copy->json('data.year.name'))->toBe('2027-28')
        ->and($copy->json('data.applies_to.streams'))->toBe([['id' => $s['science'], 'name' => 'Science']])
        ->and(collect($copy->json('data.heads.0.items'))->map(fn ($i) => [$i['label'], $i['period_start'], $i['period_end'], $i['due_on']])->all())->toBe([
            ['Term 1', '2027-04-01', '2027-08-31', '2027-04-10'],
            ['Term 2', '2027-09-01', '2027-12-31', '2027-09-10'],
            ['Term 3', '2028-01-01', '2028-03-31', '2028-01-10'],
        ]);
    expect($b->get("/api/v1/fees/structures?year={$s['next']}")->json('data.0.name'))->toBe('Classes 11 and 12 Science')
        ->and($b->get('/api/v1/fees/structures')->json('meta.year'))->toBe($s['year']);

    // Copying a draft with an archived head leaves the head out and says so.
    $draft = $b->post('/api/v1/fees/structures', structureBody($s, 'Class 9 extras', ['9']))->json('data.id');
    $b->post("/api/v1/fees/structures/{$draft}/heads", ['head' => $s['heads']['Activity Fee'], 'amount' => '1200', 'schedule' => 'annual', 'due_day' => 1])->assertOk();
    $b->post("/api/v1/fees/structures/{$draft}/archive")->assertOk();
    $b->post("/api/v1/fees/heads/{$s['heads']['Activity Fee']}/archive")->assertOk();
    $b->post("/api/v1/fees/structures/{$draft}/copy", ['academic_year' => $s['next'], 'name' => 'Class 9 extras'])->assertCreated()
        ->assertJsonPath('skipped', ['Activity Fee'])->assertJsonPath('data.heads', []);
});

it('lets the cashier see structures but not change them, and is closed where Fees is off', function () {
    $s = $this->setup;
    $id = $this->browser->post('/api/v1/fees/structures', structureBody($s, 'Classes 9 and 10', ['9', '10']))->json('data.id');
    $cashier = $this->makeUser('Selvi Murugan', '9840077777');
    $this->grant($cashier, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($cashier, $this->chennai, ['cashier']);
    $browser = $this->signIn(self::HOST_CHENNAI, '9840077777');

    $browser->get('/api/v1/fees/structures')->assertOk()->assertJsonPath('data.0.id', $id);
    $browser->get("/api/v1/fees/structures/{$id}")->assertOk();
    $browser->post('/api/v1/fees/structures', structureBody($s, 'Mine', ['9']))->assertForbidden();
    $browser->post("/api/v1/fees/structures/{$id}/approval")->assertForbidden();

    // Madurai has Fees off.
    $this->grant($this->priya, MemberType::Staff, school: $this->madurai);
    $this->giveRoles($this->priya, $this->madurai, ['accountant']);
    $this->signIn(self::HOST_MADURAI, 'priya@srividya.example')->get('/api/v1/fees/structures')->assertForbidden()->assertJsonPath('code', 'module_off');
});

it('says two structures could meet one student only when every part of who they apply to meets', function () {
    $a = new Applicability([1, 2], [], [], 'all', 'all');
    expect($a->overlaps(new Applicability([2, 3], [], [], 'all', 'all')))->toBeTrue()
        ->and($a->overlaps(new Applicability([3], [], [], 'all', 'all')))->toBeFalse()
        ->and((new Applicability([1], [7], ['en'], 'new', 'none'))->overlaps(new Applicability([1], [8], ['en'], 'all', 'all')))->toBeFalse()
        ->and((new Applicability([1], [7], ['en'], 'new', 'none'))->overlaps(new Applicability([1], [], ['ta'], 'all', 'all')))->toBeFalse()
        ->and((new Applicability([1], [7], ['en'], 'new', 'none'))->overlaps(new Applicability([1], [], [], 'continuing', 'all')))->toBeFalse()
        ->and((new Applicability([1], [7], ['en'], 'new', 'none'))->overlaps(new Applicability([1], [], [], 'all', 'only')))->toBeFalse()
        ->and((new Applicability([1], [7], ['en'], 'new', 'none'))->overlaps(new Applicability([1], [7, 8], [], 'new', 'all')))->toBeTrue();
});
