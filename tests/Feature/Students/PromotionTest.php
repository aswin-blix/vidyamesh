<?php

use App\Modules\Students\Models\PromotionDecision;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Browser;

/*
| Promotion into the next academic year and the rollover (decision 108, Phase 2 M5 part C).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $this->travelTo(now()->setDate(2027, 4, 20));
});

/**
 * Chennai's 2026-27 (current) with Class 9 A and B and Class 10 A, and 2027-28 (planned) with
 * the same sections copied. Kavya, Nila and Arjun are in 9 A, Meena in 10 A, the school's last class.
 */
function promotionSetup(Browser $browser): array
{
    $browser->post('/api/v1/structure/classes/presets', ['from' => '9', 'to' => '10'])->assertCreated();
    $classes = collect($browser->get('/api/v1/structure/classes')->json('data'))->pluck('id', 'name');
    $year = $browser->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $browser->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $classes['Class 9'], 'names' => ['A', 'B'], 'medium' => 'en'])->assertCreated();
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $classes['Class 10'], 'names' => ['A'], 'medium' => 'en'])->assertCreated();
    $next = $browser->post('/api/v1/academic-years', ['name' => '2027-28', 'starts_on' => '2027-06-01', 'ends_on' => '2028-04-30'])->json('data.id');
    $browser->post("/api/v1/academic-years/{$next}/sections/copy", ['from' => $year])->assertOk();

    $sections = collect($browser->get('/api/v1/students/choices')->json('data.years'))->firstWhere('id', $year)['sections'];
    $sections = collect($sections)->pluck('id', 'label');
    $admit = fn (string $name, string $section) => $browser->post('/api/v1/students', ['section' => $sections[$section], 'admission_date' => '2026-06-01', 'full_name' => $name, 'date_of_birth' => '2012-03-14', 'gender' => 'female'])->assertCreated()->json('data.id');

    return [
        'year' => $year, 'next' => $next, '9A' => $sections['Class 9 A'], '10A' => $sections['Class 10 A'],
        'kavya' => $admit('Kavya Murugan', 'Class 9 A'), 'nila' => $admit('Nila Rajan', 'Class 9 A'), 'arjun' => $admit('Arjun Iyer', 'Class 9 A'),
        'meena' => $admit('Meena Sundaram', 'Class 10 A'),
    ];
}

/** The section's promotion page, with each student's enrollment ID by name. */
function promotionPage(Browser $browser, string $section): array
{
    $page = $browser->get("/api/v1/students/promotion/sections/{$section}")->assertOk()->json('data');
    $page['by_name'] = collect($page['students'])->keyBy('student.name')->all();

    return $page;
}

it('promotes and keeps back a section\'s students into the next year, leaving this year\'s enrollments as they were', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = promotionSetup($priya);

    $overview = $priya->get('/api/v1/students/promotion')->assertOk()->json('data');
    expect($overview['year']['name'])->toBe('2026-27')
        ->and($overview['next_year'])->toMatchArray(['id' => $ids['next'], 'name' => '2027-28', 'status' => 'planned', 'sections' => 3])
        ->and(collect($overview['sections'])->map(fn ($s) => [$s['label'], $s['waiting'], $s['promoted']])->all())
        ->toBe([['Class 9 A', 3, 0], ['Class 9 B', 0, 0], ['Class 10 A', 1, 0]]);

    $page = promotionPage($priya, $ids['9A']);
    $next = collect($page['options']['promote'])->pluck('id', 'label');
    $keep = collect($page['options']['detain'])->pluck('id', 'label');
    expect($page['next_class'])->toBe('Class 10')
        ->and($next->keys()->all())->toBe(['Class 10 A'])
        ->and($keep->keys()->all())->toBe(['Class 9 A', 'Class 9 B'])
        ->and($page['by_name']['Kavya Murugan']['proposal'])->toBe(['decision' => 'promote', 'section' => $next['Class 10 A']]);

    $priya->post("/api/v1/students/sections/{$ids['9A']}/roll", ['rule' => 'name'])->assertOk();
    $kavya = $page['by_name']['Kavya Murugan']['id'];
    $nila = $page['by_name']['Nila Rajan']['id'];

    // Passing out is only for the last class; a section of the wrong class is refused.
    $priya->post("/api/v1/students/promotion/sections/{$ids['9A']}", ['decisions' => [['enrollment' => $kavya, 'decision' => 'complete']]])
        ->assertStatus(422)->assertJsonValidationErrors('decisions.0');
    $priya->post("/api/v1/students/promotion/sections/{$ids['9A']}", ['decisions' => [['enrollment' => $kavya, 'decision' => 'promote', 'section' => $keep['Class 9 B']]]])
        ->assertStatus(422)->assertJsonValidationErrors('decisions.0');

    $done = $priya->post("/api/v1/students/promotion/sections/{$ids['9A']}", ['decisions' => [
        ['enrollment' => $kavya, 'decision' => 'promote', 'section' => $next['Class 10 A']],
        ['enrollment' => $nila, 'decision' => 'detain', 'section' => $keep['Class 9 B']],
    ]])->assertOk()->json();
    expect($done['meta']['done'])->toBe(2);
    $after = collect($done['data']['students'])->keyBy('student.name');
    expect($after['Kavya Murugan'])->toMatchArray(['status' => 'promoted', 'went_to' => 'Class 10 A', 'roll_no' => 2])
        ->and($after['Nila Rajan'])->toMatchArray(['status' => 'detained', 'went_to' => 'Class 9 B'])
        // Left out, so still waiting.
        ->and($after['Arjun Iyer'])->toMatchArray(['status' => 'enrolled', 'went_to' => null])
        ->and($done['data']['batches'])->toHaveCount(1)
        ->and($done['data']['batches'][0])->toMatchArray(['counts' => ['promote' => 1, 'detain' => 1], 'may_undo' => true]);

    // This year's enrollment keeps its class, section and roll number; the new one waits in next year's section.
    $student = $priya->get("/api/v1/students/{$ids['kavya']}")->json('data');
    $enrollments = collect($student['enrollments'])->keyBy('year.name');
    expect($student['status'])->toBe('active')
        ->and($enrollments['2026-27'])->toMatchArray(['status' => 'promoted', 'joined_on' => '2026-06-01', 'left_on' => null])
        ->and($enrollments['2026-27']['section']['label'])->toBe('Class 9 A')
        ->and($enrollments['2027-28'])->toMatchArray(['status' => 'enrolled', 'joined_on' => '2027-06-01'])
        ->and($enrollments['2027-28']['section']['label'])->toBe('Class 10 A');

    // Still in this year's class list and student list.
    expect(collect($priya->get("/api/v1/students/sections/{$ids['9A']}")->json('data.students'))->pluck('student.name')->sort()->values()->all())
        ->toBe(['Arjun Iyer', 'Kavya Murugan', 'Nila Rajan'])
        ->and(collect($priya->get('/api/v1/students')->json('data'))->pluck('name')->sort()->values()->all())
        ->toBe(['Arjun Iyer', 'Kavya Murugan', 'Meena Sundaram', 'Nila Rajan']);

    // Decided once: a second promotion of the same student is refused.
    $priya->post("/api/v1/students/promotion/sections/{$ids['9A']}", ['decisions' => [['enrollment' => $kavya, 'decision' => 'promote', 'section' => $next['Class 10 A']]]])
        ->assertStatus(422)->assertJsonValidationErrors('decisions.0');

    $overview = $priya->get('/api/v1/students/promotion')->json('data.sections.0');
    expect($overview)->toMatchArray(['label' => 'Class 9 A', 'waiting' => 1, 'promoted' => 1, 'detained' => 1]);

    // The decisions are kept as they were made.
    $this->inSchool($this->chennai, function () {
        expect(fn () => DB::transaction(fn () => PromotionDecision::query()->delete()))->toThrow(QueryException::class)
            ->and(fn () => DB::transaction(fn () => PromotionDecision::query()->update(['decision' => 'detain'])))->toThrow(QueryException::class);
    });
});

it('passes out the last class: the student becomes an alumnus, and can still be given a TC', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = promotionSetup($priya);
    $page = promotionPage($priya, $ids['10A']);
    expect($page['next_class'])->toBeNull()
        ->and($page['options']['promote'])->toBe([])
        ->and($page['by_name']['Meena Sundaram']['proposal'])->toBe(['decision' => 'complete', 'section' => null]);

    $meena = $page['by_name']['Meena Sundaram']['id'];
    $priya->post("/api/v1/students/promotion/sections/{$ids['10A']}", ['decisions' => [['enrollment' => $meena, 'decision' => 'promote', 'section' => $page['options']['detain'][0]['id']]]])
        ->assertStatus(422)->assertJsonValidationErrors('decisions.0');
    $priya->post("/api/v1/students/promotion/sections/{$ids['10A']}", ['decisions' => [['enrollment' => $meena, 'decision' => 'complete']]])->assertOk();

    $student = $priya->get("/api/v1/students/{$ids['meena']}")->json('data');
    expect($student['status'])->toBe('alumni')
        ->and($student['enrollments'])->toHaveCount(1)
        ->and($student['enrollments'][0])->toMatchArray(['status' => 'completed', 'left_on' => '2027-04-30'])
        ->and($student['status_history'][0])->toMatchArray(['from' => 'active', 'to' => 'alumni', 'on' => '2027-04-30', 'reason' => 'Passed out of Class 10']);

    $tcs = $priya->get("/api/v1/students/{$ids['meena']}/transfer-certificates")->assertOk()->json('meta');
    expect($tcs['may_ask'])->toBeTrue()->and($tcs['last_attended_on'])->toBe('2027-04-30');
});

it('takes a promotion back until the new enrollments are used, and the students can be promoted again', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = promotionSetup($priya);
    $page = promotionPage($priya, $ids['9A']);
    $tenA = $page['options']['promote'][0]['id'];
    $kavya = $page['by_name']['Kavya Murugan']['id'];
    $batch = $priya->post("/api/v1/students/promotion/sections/{$ids['9A']}", ['decisions' => [['enrollment' => $kavya, 'decision' => 'promote', 'section' => $tenA]]])->json('data.batches.0.id');

    $priya->post("/api/v1/students/promotion/batches/{$batch}/undo", [])->assertStatus(422)->assertJsonValidationErrors('reason');
    $undone = $priya->post("/api/v1/students/promotion/batches/{$batch}/undo", ['reason' => 'Kavya\'s re-test result came late'])->assertOk()->json('data');
    expect(collect($undone['students'])->firstWhere('id', $kavya))->toMatchArray(['status' => 'enrolled', 'went_to' => null])
        ->and($undone['batches'][0])->toMatchArray(['undo_reason' => 'Kavya\'s re-test result came late', 'may_undo' => false]);
    $priya->post("/api/v1/students/promotion/batches/{$batch}/undo", ['reason' => 'Again'])->assertStatus(422)->assertJsonValidationErrors('batch');

    // The new enrollment is cancelled, not deleted, and out of every list.
    expect(DB::connection('owner')->table('student_enrollments')->where('status', 'cancelled')->count())->toBe(1);
    expect(collect($priya->get("/api/v1/students/{$ids['kavya']}")->json('data.enrollments'))->pluck('year.name')->all())->toBe(['2026-27']);

    // Promoted again, and this time the next year's section is numbered: the promotion is in use.
    $again = $priya->post("/api/v1/students/promotion/sections/{$ids['9A']}", ['decisions' => [['enrollment' => $kavya, 'decision' => 'promote', 'section' => $tenA]]])->assertOk()->json('data.batches.0');
    expect($again['may_undo'])->toBeTrue();
    $priya->post("/api/v1/students/sections/{$tenA}/roll", ['rule' => 'name'])->assertOk();
    expect(promotionPage($priya, $ids['9A'])['batches'][0]['may_undo'])->toBeFalse();
    $priya->post("/api/v1/students/promotion/batches/{$again['id']}/undo", ['reason' => 'Mistake'])->assertStatus(422)->assertJsonValidationErrors('batch');

    // Passing out is taken back too: studying again, and the history says why.
    $meena = promotionPage($priya, $ids['10A'])['by_name']['Meena Sundaram']['id'];
    $out = $priya->post("/api/v1/students/promotion/sections/{$ids['10A']}", ['decisions' => [['enrollment' => $meena, 'decision' => 'complete']]])->json('data.batches.0.id');
    $priya->post("/api/v1/students/promotion/batches/{$out}/undo", ['reason' => 'Supplementary exam'])->assertOk();
    $student = $priya->get("/api/v1/students/{$ids['meena']}")->json('data');
    expect($student['status'])->toBe('active')
        ->and($student['enrollments'][0])->toMatchArray(['status' => 'enrolled', 'left_on' => null])
        ->and($student['status_history'][0])->toMatchArray(['to' => 'active', 'reason' => 'Promotion taken back: Supplementary exam']);
});

it('lets the principal and school admin promote; the vice principal and class teacher cannot', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = promotionSetup($priya);
    $vice = $this->makeUser('Lalitha Venkat', '9840033333');
    $this->grant($vice, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($vice, $this->chennai, ['vice_principal']);
    $browser = $this->signIn(self::HOST_CHENNAI, '9840033333');

    $browser->get('/api/v1/students/promotion')->assertForbidden();
    $browser->get("/api/v1/students/promotion/sections/{$ids['9A']}")->assertForbidden();

    $principal = $this->makeUser('Sundar Rajan', '9840044444');
    $this->grant($principal, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($principal, $this->chennai, ['principal']);
    $this->signIn(self::HOST_CHENNAI, '9840044444')->get("/api/v1/students/promotion/sections/{$ids['9A']}")->assertOk();
});

it('refuses to promote until the next year is added', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->post('/api/v1/structure/classes/presets', ['from' => '9', 'to' => '10'])->assertCreated();
    $nine = collect($priya->get('/api/v1/structure/classes')->json('data'))->firstWhere('name', 'Class 9')['id'];
    $year = $priya->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $priya->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    $priya->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $nine, 'names' => ['A'], 'medium' => 'en'])->assertCreated();
    $section = $priya->get('/api/v1/students/choices')->json('data.years.0.sections.0.id');
    $priya->post('/api/v1/students', ['section' => $section, 'admission_date' => '2026-06-01', 'full_name' => 'Kavya Murugan', 'date_of_birth' => '2012-03-14', 'gender' => 'female'])->assertCreated();

    expect($priya->get('/api/v1/students/promotion')->json('data.next_year'))->toBeNull();
    $page = promotionPage($priya, $section);
    expect($page['next_year'])->toBeNull()->and($page['options'])->toBe(['promote' => [], 'detain' => []]);
    $priya->post("/api/v1/students/promotion/sections/{$section}", ['decisions' => [['enrollment' => $page['students'][0]['id'], 'decision' => 'detain', 'section' => $section]]])
        ->assertStatus(422)->assertJsonValidationErrors('section');
});
