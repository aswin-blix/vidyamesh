<?php

use App\Modules\Students\Models\EnrollmentEvent;
use App\Modules\Students\Models\EnrollmentSubject;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Browser;

/*
| The rest of each year's enrollment (decision 92, part B): roll numbers, houses, subject choices,
| batch members, moving section, and the history.
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin', 'principal']);
});

/**
 * Chennai's 2026-27 (active) with Class 6 A and 6 B; English for all and Tamil or Hindi as the
 * second language; the four colour houses; and Arjun, Bala, Divya and Kavya in 6 A, Ezhil in 6 B.
 *
 * @return array<string, string> public IDs: year, sections by label, subjects and enrollments by first name
 */
function classListSetup(Browser $browser): array
{
    $browser->post('/api/v1/structure/classes/presets', ['from' => '6', 'to' => '6'])->assertCreated();
    $six = $browser->get('/api/v1/structure/classes')->json('data.0.id');
    $year = $browser->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $browser->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $six, 'names' => ['A', 'B'], 'medium' => 'en'])->assertCreated();
    $sections = collect($browser->get('/api/v1/students/choices')->json('data.years.0.sections'))->pluck('id', 'label')->all();

    $subject = fn (string $name) => $browser->post('/api/v1/structure/subjects', ['name' => $name, 'kind' => 'language'])->assertCreated()->json('data.id');
    $ids = ['year' => $year, ...$sections, 'english' => $subject('English'), 'tamil' => $subject('Tamil'), 'hindi' => $subject('Hindi')];
    $browser->put("/api/v1/academic-years/{$year}/class-subjects", ['school_class_id' => $six, 'subjects' => [
        ['subject_id' => $ids['english']],
        ['subject_id' => $ids['tamil'], 'elective_group' => 'Second language'],
        ['subject_id' => $ids['hindi'], 'elective_group' => 'Second language'],
    ]])->assertOk();
    $browser->post('/api/v1/structure/houses/usual', ['keys' => ['red', 'blue', 'green', 'yellow']])->assertCreated();

    foreach ([['Kavya Murugan', 'female', 'Class 6 A'], ['Arjun Senthil', 'male', 'Class 6 A'], ['Divya Rajan', 'female', 'Class 6 A'], ['Bala Krishnan', 'male', 'Class 6 A'], ['Ezhil Arasan', 'male', 'Class 6 B']] as [$name, $gender, $section]) {
        $student = $browser->post('/api/v1/students', [
            'section' => $sections[$section], 'admission_date' => '2026-06-01', 'full_name' => $name, 'date_of_birth' => '2015-03-14', 'gender' => $gender,
        ])->assertCreated();
        $ids[strtok($name, ' ')] = $student->json('data.enrollments.0.id');
    }

    return $ids;
}

it('numbers a section by a rule, refuses a roll number already given, and fills in houses balanced by gender', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = classListSetup($priya);
    $section = "/api/v1/students/sections/{$ids['Class 6 A']}";
    $roll = fn ($response) => array_map(fn ($s) => [$s['roll_no'], $s['student']['name']], $response->json('data.students'));

    $girls = $priya->post("{$section}/roll", ['rule' => 'girls_first'])->assertOk()->assertJsonPath('meta.changed', 4);
    expect($roll($girls))->toBe([[1, 'Divya Rajan'], [2, 'Kavya Murugan'], [3, 'Arjun Senthil'], [4, 'Bala Krishnan']]);

    $priya->put("/api/v1/students/enrollments/{$ids['Arjun']}", ['roll_no' => 2])
        ->assertStatus(422)->assertJsonValidationErrors(['roll_no' => __('students.enrollment.roll_taken', ['roll' => 2, 'name' => 'Kavya Murugan'])]);
    $priya->put("/api/v1/students/enrollments/{$ids['Arjun']}", ['roll_no' => 1000])->assertStatus(422)->assertJsonValidationErrors('roll_no');
    $priya->post("{$section}/roll", ['rule' => 'shortest_first'])->assertStatus(422)->assertJsonValidationErrors('rule');

    // By name: every number moves, and a number can pass from one student to another.
    $byName = $priya->post("{$section}/roll", ['rule' => 'name'])->assertOk()->assertJsonPath('meta.changed', 4);
    expect($roll($byName))->toBe([[1, 'Arjun Senthil'], [2, 'Bala Krishnan'], [3, 'Divya Rajan'], [4, 'Kavya Murugan']]);
    $priya->post("{$section}/roll", ['rule' => 'name'])->assertOk()->assertJsonPath('meta.changed', 0);

    $kavya = $priya->get("/api/v1/students/enrollments/{$ids['Kavya']}")->assertOk();
    expect(array_map(fn ($e) => [$e['kind'], $e['from'], $e['to'], $e['reason'], $e['by']], $kavya->json('data.history')))->toBe([
        ['roll_change', '2', '4', 'Section numbered by name', 'Priya Raghavan'],
        ['roll_change', null, '2', 'Section numbered girls first', 'Priya Raghavan'],
    ]);
    expect(DB::connection('owner')->table('audit_logs')->where('event', 'student_enrollment.updated')->count())->toBe(8);

    // Houses in name order (Blue, Green, Red, Yellow), each going to the fewest of the student's gender.
    $houses = $priya->post("{$section}/houses")->assertOk()->assertJsonPath('meta.changed', 4);
    expect(array_map(fn ($s) => [$s['student']['name'], $s['house']['name']], $houses->json('data.students')))->toBe([
        ['Arjun Senthil', 'Blue House'], ['Bala Krishnan', 'Green House'], ['Divya Rajan', 'Red House'], ['Kavya Murugan', 'Yellow House'],
    ]);
    $priya->post("{$section}/houses")->assertOk()->assertJsonPath('meta.changed', 0);
    // 6 B's Ezhil is a boy: Red and Yellow have no boy in 6 B either, so the year's counts and the name decide.
    $priya->post("/api/v1/students/sections/{$ids['Class 6 B']}/houses")->assertOk()->assertJsonPath('data.students.0.house.name', 'Blue House');

    $priya->put("/api/v1/students/enrollments/{$ids['Kavya']}", ['house' => null, 'roll_no' => 9])->assertOk()
        ->assertJsonPath('data.house', null)->assertJsonPath('data.roll_no', 9)
        ->assertJsonPath('data.history.0.kind', 'house_change')->assertJsonPath('data.history.0.from', 'Yellow House');
});

it('keeps each student\'s choices, and batch members who take the batch\'s subject', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = classListSetup($priya);
    $section = "/api/v1/students/sections/{$ids['Class 6 A']}";

    $detail = $priya->get($section)->assertOk();
    expect($detail->json('data.subjects.0.name'))->toBe('English')
        ->and($detail->json('data.groups'))->toBe([['key' => 'second language', 'name' => 'Second language', 'subjects' => [
            ['id' => $ids['tamil'], 'name' => 'Tamil'], ['id' => $ids['hindi'], 'name' => 'Hindi'],
        ]]]);

    $priya->put("{$section}/choices", ['choices' => [$ids['Kavya'] => ['second language' => $ids['tamil']], $ids['Divya'] => ['second language' => $ids['english']]]])
        ->assertStatus(422)->assertJsonValidationErrors(["choices.{$ids['Divya']}" => 'Divya Rajan: '.__('students.enrollment.choice_invalid', ['group' => 'Second language', 'class' => 'Class 6'])]);
    $priya->put("{$section}/choices", ['choices' => [$ids['Ezhil'] => ['second language' => $ids['tamil']]]])
        ->assertStatus(422)->assertJsonValidationErrors(['choices' => __('students.enrollment.not_in_section')]);
    // Nothing of a refused save is kept.
    expect(DB::connection('owner')->table('enrollment_subjects')->count())->toBe(0);
    $saved = $priya->put("{$section}/choices", ['choices' => [$ids['Kavya'] => ['second language' => $ids['tamil']], $ids['Arjun'] => ['second language' => $ids['hindi']]]])->assertOk();
    expect(collect($saved->json('data.students'))->pluck('choices', 'student.name')->all())->toMatchArray([
        'Kavya Murugan' => ['second language' => $ids['tamil']], 'Arjun Senthil' => ['second language' => $ids['hindi']], 'Divya Rajan' => [],
    ]);

    $batches = "/api/v1/academic-years/{$ids['year']}/batches";
    $hindi = $priya->post($batches, ['name' => 'Class 6 Hindi', 'kind' => 'language', 'subject_id' => $ids['hindi']])->assertCreated()->json('data.id');
    $club = $priya->post($batches, ['name' => 'Eco Club', 'kind' => 'club'])->assertCreated()->json('data.id');

    $priya->post("/api/v1/students/batches/{$hindi}/takers")->assertOk()->assertJsonPath('meta.added', 1)
        ->assertJsonPath('data.members.0.student.name', 'Arjun Senthil')->assertJsonPath('data.members.0.section', 'Class 6 A');
    $priya->post("/api/v1/students/batches/{$hindi}/takers")->assertOk()->assertJsonPath('meta.added', 0);
    $priya->post("/api/v1/students/batches/{$hindi}/members", ['students' => [$ids['Kavya']]])
        ->assertStatus(422)->assertJsonValidationErrors(['batches' => __('students.enrollment.batch_subject', ['name' => 'Kavya Murugan', 'subject' => 'Hindi', 'batch' => 'Class 6 Hindi'])]);
    $priya->post("/api/v1/students/batches/{$club}/takers")
        ->assertStatus(422)->assertJsonValidationErrors(['batch' => __('students.batches.no_subject', ['batch' => 'Eco Club'])]);
    $priya->post("/api/v1/students/batches/{$club}/members", ['students' => [$ids['Kavya'], $ids['Ezhil']]])->assertOk()
        ->assertJsonPath('meta.added', 2)->assertJsonCount(2, 'data.members');

    $lists = $priya->get('/api/v1/students/class-lists')->assertOk();
    expect($lists->json('data.sections.0'))->toMatchArray(['label' => 'Class 6 A', 'students' => 4, 'with_roll' => 0, 'with_house' => 0, 'groups' => 1, 'with_choices' => 2])
        ->and(collect($lists->json('data.batches'))->pluck('members', 'name')->all())->toBe(['Class 6 Hindi' => 1, 'Eco Club' => 2]);

    // Arjun changes to Tamil: he leaves the Hindi batch.
    $arjun = $priya->put("/api/v1/students/enrollments/{$ids['Arjun']}", ['choices' => ['Second language' => $ids['tamil']]])->assertOk();
    expect($arjun->json('data.groups.0.chosen.name'))->toBe('Tamil')
        ->and(array_map(fn ($e) => [$e['kind'], $e['from'], $e['to']], array_slice($arjun->json('data.history'), 0, 2)))->toBe([
            ['batch_left', 'Class 6 Hindi', null], ['subject_change', 'Second language: Hindi', 'Second language: Tamil'],
        ]);
    $priya->get("/api/v1/students/batches/{$hindi}")->assertOk()->assertJsonCount(0, 'data.members');

    // The student's own batches, set at once; then taken out from the batch's page.
    $priya->put("/api/v1/students/enrollments/{$ids['Divya']}", ['batches' => [$club]])->assertOk()->assertJsonPath('data.batches.0.name', 'Eco Club');
    $priya->delete("/api/v1/students/batches/{$club}/members/{$ids['Kavya']}")->assertOk()->assertJsonCount(2, 'data.members');
    $priya->delete("/api/v1/students/batches/{$club}/members/{$ids['Kavya']}")
        ->assertStatus(422)->assertJsonValidationErrors(['student' => __('students.batches.not_member')]);
});

it('moves a student to another section from a date for a reason, and empties the roll number', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = classListSetup($priya);
    $priya->post("/api/v1/students/sections/{$ids['Class 6 A']}/roll", ['rule' => 'name'])->assertOk();
    $move = "/api/v1/students/enrollments/{$ids['Kavya']}/move";

    $priya->post($move, ['section' => $ids['Class 6 A'], 'effective_on' => '2026-07-01', 'reason' => 'Parent asked'])
        ->assertStatus(422)->assertJsonValidationErrors(['section' => __('students.enrollment.section_same')]);
    $priya->post($move, ['section' => $ids['Class 6 B'], 'effective_on' => '2027-05-10', 'reason' => 'Parent asked'])
        ->assertStatus(422)->assertJsonValidationErrors(['effective_on' => __('students.enrollment.moved_outside', ['from' => '01/06/2026', 'to' => '30/04/2027'])]);
    $priya->post($move, ['section' => $ids['Class 6 B'], 'effective_on' => '2026-07-01'])->assertStatus(422)->assertJsonValidationErrors('reason');

    $moved = $priya->post($move, ['section' => $ids['Class 6 B'], 'effective_on' => '2026-07-01', 'reason' => 'Parent asked for the Tamil medium section'])->assertOk()
        ->assertJsonPath('data.section.label', 'Class 6 B')->assertJsonPath('data.roll_no', null)
        ->assertJsonPath('meta.sections.0.label', 'Class 6 A');
    expect(array_map(fn ($e) => [$e['kind'], $e['from'], $e['to'], $e['effective_on'], $e['reason']], array_slice($moved->json('data.history'), 0, 2)))->toBe([
        ['section_change', 'Class 6 A', 'Class 6 B', '2026-07-01', 'Parent asked for the Tamil medium section'],
        ['roll_change', '4', null, '2026-07-01', 'Parent asked for the Tamil medium section'],
    ]);
    expect(array_column($priya->get("/api/v1/students?section={$ids['Class 6 B']}")->json('data'), 'name'))->toBe(['Ezhil Arasan', 'Kavya Murugan']);

    // The history is never changed or deleted.
    $this->inSchool($this->chennai, function () {
        expect(fn () => DB::transaction(fn () => EnrollmentEvent::query()->delete()))->toThrow(QueryException::class)
            ->and(fn () => DB::transaction(fn () => EnrollmentEvent::query()->update(['reason' => 'Changed'])))->toThrow(QueryException::class);
    });
});

it('changes nothing in a closed year, and lets only those with the permission change', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = classListSetup($priya);

    // An exam controller sees the lists but changes nothing.
    $selvi = $this->makeUser('Selvi Kannan', '9840022222', 'selvi@srividya.example');
    $this->grant($selvi, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($selvi, $this->chennai, ['exam_controller']);
    $viewer = $this->signIn(self::HOST_CHENNAI, 'selvi@srividya.example');
    $viewer->get("/api/v1/students/sections/{$ids['Class 6 A']}")->assertOk();
    $viewer->get("/api/v1/students/enrollments/{$ids['Kavya']}")->assertOk();
    $viewer->post("/api/v1/students/sections/{$ids['Class 6 A']}/roll", ['rule' => 'name'])->assertForbidden();
    $viewer->put("/api/v1/students/enrollments/{$ids['Kavya']}", ['roll_no' => 1])->assertForbidden();
    $viewer->post("/api/v1/students/enrollments/{$ids['Kavya']}/move", ['section' => $ids['Class 6 B'], 'effective_on' => '2026-07-01', 'reason' => 'x'])->assertForbidden();

    $admin = $priya;
    $admin->put("/api/v1/students/sections/{$ids['Class 6 A']}/choices", ['choices' => [$ids['Kavya'] => ['second language' => $ids['tamil']]]])->assertOk();
    DB::connection('owner')->table('academic_years')->where('ulid', $ids['year'])->update(['status' => 'closed', 'is_current' => false]);

    $admin->put("/api/v1/students/enrollments/{$ids['Kavya']}", ['roll_no' => 1])
        ->assertStatus(422)->assertJsonValidationErrors(['enrollment' => __('students.enrollment.year_closed', ['year' => '2026-27'])]);
    $admin->post("/api/v1/students/sections/{$ids['Class 6 A']}/houses")->assertStatus(422)->assertJsonValidationErrors('section');
    // The database refuses it too.
    $this->inSchool($this->chennai, function () {
        expect(fn () => DB::transaction(fn () => EnrollmentSubject::query()->delete()))->toThrow(QueryException::class);
    });
});
