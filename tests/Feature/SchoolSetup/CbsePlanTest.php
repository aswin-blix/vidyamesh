<?php

use Illuminate\Support\Facades\DB;

/*
| The ready-made CBSE plan of each class's subjects (decision 93).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin', 'principal']);
});

it('fills each class without a list from the CBSE plan, adds the subjects it needs, and leaves a class that has one', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $year = $priya->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30', 'terms' => [
        ['name' => 'Term I', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'],
    ]])->assertCreated()->json('data.id');
    $priya->post('/api/v1/structure/classes/presets', ['from' => 'LKG', 'to' => '12'])->assertCreated();
    $priya->post('/api/v1/structure/streams/usual', ['keys' => ['science', 'commerce']])->assertCreated();
    // The school's own Tamil is used, not added again; Class 1 already has its subjects.
    $tamil = $priya->post('/api/v1/structure/subjects', ['name' => 'Tamil', 'code' => 'TAM', 'kind' => 'language'])->assertCreated()->json('data.id');
    $classOne = collect($priya->get('/api/v1/structure/classes')->json('data'))->firstWhere('code', '1')['id'];
    $english = $priya->post('/api/v1/structure/subjects', ['name' => 'English', 'code' => 'ENG', 'kind' => 'language'])->assertCreated()->json('data.id');
    $priya->put("/api/v1/academic-years/{$year}/class-subjects", ['school_class_id' => $classOne, 'subjects' => [['subject_id' => $english]]])->assertOk();

    $done = $priya->post("/api/v1/academic-years/{$year}/class-subjects/cbse-plan")->assertOk();
    // 14 classes and two streams of 11 and 12: 18 lists, Class 1's left as it was.
    expect($done->json('data'))->toMatchArray(['lists' => 17, 'skipped' => 1]);

    $entries = collect($priya->get("/api/v1/class-subjects?year={$year}")->assertOk()->json('data'))
        ->keyBy(fn (array $e) => trim($e['class']['name'].' '.($e['stream']['name'] ?? '')));
    $names = fn (string $key) => array_map(fn (array $s) => $s['subject']['name'].($s['elective_group'] ? " ({$s['elective_group']})" : ''), $entries[$key]['subjects']);
    expect($names('Class 1'))->toBe(['English'])
        ->and($names('Class 4'))->toBe(['English', 'Hindi (Second language)', 'Tamil (Second language)', 'Mathematics', 'Environmental Studies', 'Art Education', 'Physical Education'])
        ->and($names('Class 10'))->toContain('English Language and Literature', 'Mathematics Standard (Mathematics)', 'Mathematics Basic (Mathematics)', 'Information Technology (Skill subject)')
        ->and($names('Class 12'))->toBe(['English Core'])
        ->and($names('Class 11 Science'))->toBe([
            'Physics', 'Chemistry', 'Mathematics (Elective)', 'Biology (Elective)',
            'Computer Science (Fifth subject)', 'Informatics Practices (Fifth subject)', 'Physical Education (Fifth subject)', 'Biotechnology (Fifth subject)',
        ])
        ->and($entries->has('Class 11 Humanities'))->toBeFalse();

    // Subjects added as the subjects list adds them, with CBSE's codes; the school's Tamil was used.
    $subjects = collect($priya->get('/api/v1/structure/subjects')->json('data'))->keyBy('name');
    expect($subjects['Tamil']['id'])->toBe($tamil)
        ->and($subjects['English Language and Literature'])->toMatchArray(['code' => 'ELL', 'board_code' => '184', 'kind' => 'language'])
        ->and($subjects['Mathematics'])->toMatchArray(['code' => 'MAT', 'board_code' => '041'])
        ->and($done->json('data.subjects'))->toBe($subjects->count() - 2);

    // Again: every list is there now.
    $priya->post("/api/v1/academic-years/{$year}/class-subjects/cbse-plan")->assertOk()->assertJsonPath('data', ['lists' => 0, 'skipped' => 18, 'subjects' => 0]);
    expect(DB::connection('owner')->table('audit_logs')->where('event', 'school.class_subjects_updated')->count())->toBe(1 + 17);
});

it('asks for the classes first, and changes nothing in a closed year', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $year = $priya->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30', 'terms' => [
        ['name' => 'Term I', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'],
    ]])->assertCreated()->json('data.id');
    $priya->post("/api/v1/academic-years/{$year}/class-subjects/cbse-plan")
        ->assertStatus(422)->assertJsonValidationErrors(['year' => __('school_setup.subjects.plan_no_classes')]);

    DB::connection('owner')->table('academic_years')->where('ulid', $year)->update(['status' => 'active']);
    DB::connection('owner')->table('academic_years')->where('ulid', $year)->update(['status' => 'closed']);
    $priya->post("/api/v1/academic-years/{$year}/class-subjects/cbse-plan")->assertStatus(422)->assertJsonValidationErrors('year');
});
