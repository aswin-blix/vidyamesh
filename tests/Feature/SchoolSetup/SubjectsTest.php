<?php

use App\Modules\SchoolSetup\Models\ClassSubject;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
| Subjects, and the subjects of each class in a year (decision 85, part C).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin', 'principal']);
    $this->giveRoles($this->arun, $this->coimbatore, ['principal']);
});

/** Chennai's Classes 6 and 11, two streams, the usual subjects and 2026-27, active. Public IDs by short name. */
function subjectSetup(object $browser): array
{
    $browser->post('/api/v1/structure/classes/presets', ['from' => '6', 'to' => '6'])->assertCreated();
    $browser->post('/api/v1/structure/classes/presets', ['from' => '11', 'to' => '11'])->assertCreated();
    $classes = collect($browser->get('/api/v1/structure/classes')->json('data'))->pluck('id', 'code');
    $add = fn (string $list, array $item) => $browser->post("/api/v1/structure/{$list}", $item)->assertCreated()->json('data.id');
    $ids = ['six' => $classes['6'], 'eleven' => $classes['11'], 'science' => $add('streams', ['name' => 'Science']), 'commerce' => $add('streams', ['name' => 'Commerce'])];
    foreach ([
        'english' => ['name' => 'English', 'kind' => 'language', 'code' => 'ENG', 'board_code' => '184'],
        'tamil' => ['name' => 'Tamil', 'name_local' => 'தமிழ்', 'kind' => 'language'],
        'hindi' => ['name' => 'Hindi', 'name_local' => 'हिंदी', 'kind' => 'language'],
        'maths' => ['name' => 'Mathematics', 'kind' => 'scholastic', 'code' => 'MAT'],
        'science_subject' => ['name' => 'Science', 'kind' => 'scholastic'],
        'physics' => ['name' => 'Physics', 'kind' => 'scholastic'],
        'chemistry' => ['name' => 'Chemistry', 'kind' => 'scholastic'],
        'accountancy' => ['name' => 'Accountancy', 'kind' => 'scholastic'],
        'art' => ['name' => 'Art Education', 'kind' => 'co_scholastic'],
    ] as $key => $subject) {
        $ids[$key] = $add('subjects', $subject);
    }
    $ids['year'] = $browser->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $browser->post("/api/v1/academic-years/{$ids['year']}/activate")->assertOk();

    return $ids;
}

/** A subject row of a class's list. */
function taking(string $subject, ?string $group = null, ?int $periods = null): array
{
    return ['subject_id' => $subject, 'elective_group' => $group, 'periods_per_week' => $periods];
}

it('keeps the school\'s subjects, with their local name and board code, and a code once', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = subjectSetup($priya);

    $subjects = collect($priya->get('/api/v1/structure/subjects')->assertOk()->json('data'))->keyBy('name');
    expect($subjects->keys()->all())->toBe(['Accountancy', 'Art Education', 'Chemistry', 'English', 'Hindi', 'Mathematics', 'Physics', 'Science', 'Tamil'])
        ->and($subjects['Tamil'])->toMatchArray(['name_local' => 'தமிழ்', 'kind' => 'language', 'code' => null])
        ->and($subjects['English']['board_code'])->toBe('184');

    // Several subjects without a code are fine; a code is used once.
    $priya->post('/api/v1/structure/subjects', ['name' => 'Computer Science', 'code' => 'mat', 'kind' => 'scholastic'])
        ->assertStatus(422)->assertJsonValidationErrors(['code' => __('school_setup.structure.taken.code', ['value' => 'mat'])]);
    $priya->post('/api/v1/structure/subjects', ['name' => 'Yoga', 'kind' => 'sport'])->assertStatus(422)->assertJsonValidationErrors('kind');
});

it('sets the subjects of a class in order, with a second-language choice, and takes one off and on again', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = subjectSetup($priya);
    $url = "/api/v1/academic-years/{$ids['year']}/class-subjects";
    $six = fn (array $subjects) => ['school_class_id' => $ids['six'], 'subjects' => $subjects];

    $saved = $priya->put($url, $six([
        taking($ids['english'], periods: 6), taking($ids['tamil'], 'Second language', 5), taking($ids['hindi'], 'second language', 5),
        taking($ids['maths'], periods: 7), taking($ids['science_subject']), taking($ids['art']),
    ]))->assertOk();
    expect(array_column(array_column($saved->json('data.subjects'), 'subject'), 'name'))->toBe(['English', 'Tamil', 'Hindi', 'Mathematics', 'Science', 'Art Education'])
        // The first spelling of a group stands for both.
        ->and(array_column($saved->json('data.subjects'), 'elective_group'))->toBe([null, 'Second language', 'Second language', null, null, null])
        ->and($saved->json('data.subjects.0.periods_per_week'))->toBe(6);

    $priya->put($url, $six([taking($ids['english']), taking($ids['tamil'], 'Third language')]))
        ->assertStatus(422)->assertJsonValidationErrors(['subjects.1.elective_group' => __('school_setup.subjects.group_too_small', ['group' => 'Third language'])]);
    $priya->put($url, $six([taking($ids['english']), taking($ids['english'])]))
        ->assertStatus(422)->assertJsonValidationErrors(['subjects.1.subject_id' => __('school_setup.subjects.repeated')]);

    // Hindi off the class: archived, not deleted. Back on: the same row returns.
    $hindiRow = $saved->json('data.subjects.2.id');
    $priya->put($url, $six([taking($ids['english']), taking($ids['maths'])]))->assertOk()->assertJsonCount(2, 'data.subjects');
    expect(ClassSubject::on('platform')->where('ulid', $hindiRow)->value('archived_at'))->not->toBeNull();
    $back = $priya->put($url, $six([taking($ids['english']), taking($ids['maths']), taking($ids['hindi'])]))->assertOk();
    expect($back->json('data.subjects.2.id'))->toBe($hindiRow);

    $log = DB::connection('owner')->table('audit_logs')->where('event', 'school.class_subjects_updated')->orderBy('id')->get();
    expect($log)->toHaveCount(3)
        ->and($log[0]->subject_label)->toBe('Class 6, 2026-27')
        ->and(json_decode($log[0]->new_values, true)['subjects'])->toBe('English; Tamil (Second language); Hindi (Second language); Mathematics; Science; Art Education')
        ->and(json_decode($log[1]->new_values, true)['subjects'])->toBe('English; Mathematics');
});

it('gives a senior class subjects of its own and per stream, never both, and lists them in class order', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = subjectSetup($priya);
    $url = "/api/v1/academic-years/{$ids['year']}/class-subjects";

    $priya->put($url, ['school_class_id' => $ids['eleven'], 'subjects' => [taking($ids['english']), taking($ids['tamil'], 'Language', 4), taking($ids['hindi'], 'Language', 4)]])->assertOk();
    $priya->put($url, ['school_class_id' => $ids['eleven'], 'stream_id' => $ids['science'], 'subjects' => [taking($ids['physics']), taking($ids['chemistry']), taking($ids['maths'])]])->assertOk();
    $priya->put($url, ['school_class_id' => $ids['eleven'], 'stream_id' => $ids['commerce'], 'subjects' => [taking($ids['accountancy'])]])->assertOk();
    $priya->put($url, ['school_class_id' => $ids['six'], 'subjects' => [taking($ids['english']), taking($ids['maths'])]])->assertOk();

    $priya->put($url, ['school_class_id' => $ids['eleven'], 'stream_id' => $ids['commerce'], 'subjects' => [taking($ids['english'])]])
        ->assertStatus(422)->assertJsonValidationErrors(['subjects.0.subject_id' => __('school_setup.subjects.whole_class', ['subject' => 'English'])]);
    $priya->put($url, ['school_class_id' => $ids['eleven'], 'subjects' => [taking($ids['english']), taking($ids['physics'])]])
        ->assertStatus(422)->assertJsonValidationErrors(['subjects.1.subject_id' => __('school_setup.subjects.in_a_stream', ['subject' => 'Physics'])]);
    $priya->put($url, ['school_class_id' => $ids['six'], 'stream_id' => $ids['science'], 'subjects' => [taking($ids['physics'])]])
        ->assertStatus(422)->assertJsonValidationErrors(['stream_id' => __('school_setup.sections.stream_senior_only')]);

    $list = $priya->get('/api/v1/class-subjects')->assertOk();
    expect(array_map(fn ($e) => trim($e['class']['name'].' '.($e['stream']['name'] ?? '')), $list->json('data')))->toBe(['Class 6', 'Class 11', 'Class 11 Commerce', 'Class 11 Science'])
        ->and($list->json('meta.year'))->toBe($ids['year']);

    // What a class takes is not archived from under it.
    $priya->post("/api/v1/structure/subjects/{$ids['accountancy']}/archive")
        ->assertStatus(422)->assertJsonValidationErrors(['item' => __('school_setup.subjects.in_use', ['class' => 'Class 11 Commerce', 'subject' => 'Accountancy', 'year' => '2026-27'])]);
    $priya->post("/api/v1/structure/streams/{$ids['commerce']}/archive")->assertStatus(422);
    $priya->put($url, ['school_class_id' => $ids['eleven'], 'stream_id' => $ids['commerce'], 'subjects' => []])->assertOk()->assertJsonPath('data', null);
    $priya->post("/api/v1/structure/subjects/{$ids['accountancy']}/archive")->assertOk();
    $priya->post("/api/v1/structure/streams/{$ids['commerce']}/archive")->assertOk();
});

it('copies last year\'s subjects into the new year, and a closed year\'s subjects never change', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = subjectSetup($priya);
    $old = $ids['year'];
    $priya->put("/api/v1/academic-years/{$old}/class-subjects", ['school_class_id' => $ids['six'], 'subjects' => [taking($ids['english'], periods: 6), taking($ids['tamil'], 'Second language'), taking($ids['hindi'], 'Second language')]])->assertOk();
    $priya->put("/api/v1/academic-years/{$old}/class-subjects", ['school_class_id' => $ids['eleven'], 'subjects' => [taking($ids['english'])]])->assertOk();

    $new = $priya->post('/api/v1/academic-years', ['name' => '2027-28', 'starts_on' => '2027-06-01', 'ends_on' => '2028-04-30'])->json('data.id');
    // Class 11 already has its own list for the new year, so it is left as it is.
    $priya->put("/api/v1/academic-years/{$new}/class-subjects", ['school_class_id' => $ids['eleven'], 'subjects' => [taking($ids['maths'])]])->assertOk();
    $priya->post("/api/v1/academic-years/{$new}/class-subjects/copy", ['from' => $old])->assertOk()->assertJson(['data' => ['added' => 3, 'skipped' => 1]]);

    $copied = collect($priya->get("/api/v1/class-subjects?year={$new}")->json('data'))->keyBy(fn ($e) => $e['class']['name']);
    expect(array_column(array_column($copied['Class 6']['subjects'], 'subject'), 'name'))->toBe(['English', 'Tamil', 'Hindi'])
        ->and($copied['Class 6']['subjects'][1]['elective_group'])->toBe('Second language')
        ->and($copied['Class 6']['subjects'][0]['periods_per_week'])->toBe(6)
        ->and(array_column(array_column($copied['Class 11']['subjects'], 'subject'), 'name'))->toBe(['Mathematics']);

    $priya->post("/api/v1/academic-years/{$new}/activate")->assertOk();
    $priya->post("/api/v1/academic-years/{$new}/make-current")->assertOk();
    $priya->post("/api/v1/academic-years/{$old}/close")->assertOk();
    $priya->put("/api/v1/academic-years/{$old}/class-subjects", ['school_class_id' => $ids['six'], 'subjects' => [taking($ids['english'])]])
        ->assertStatus(422)->assertJsonValidationErrors(['year' => __('school_setup.year_closed')]);
    // What only a closed year used can be archived.
    $priya->put("/api/v1/academic-years/{$new}/class-subjects", ['school_class_id' => $ids['six'], 'subjects' => [taking($ids['english'])]])->assertOk();
    $priya->post("/api/v1/structure/subjects/{$ids['hindi']}/archive")->assertOk();

    $this->inSchool($this->chennai, function () {
        $closed = ClassSubject::query()->whereHas('academicYear', fn ($q) => $q->where('name', '2026-27'));
        expect(fn () => DB::transaction(fn () => (clone $closed)->update(['periods_per_week' => 8])))->toThrow(QueryException::class)
            ->and(fn () => DB::transaction(fn () => ClassSubject::query()->limit(1)->delete()))->toThrow(QueryException::class);
    });
});

it('lets a class teacher only look, and keeps each school to itself', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = subjectSetup($priya);
    $url = "/api/v1/academic-years/{$ids['year']}/class-subjects";
    $priya->put($url, ['school_class_id' => $ids['six'], 'subjects' => [taking($ids['english'])]])->assertOk();

    (function () {
        $meena = $this->makeUser('Meena Rajendran', email: 'meena@srividya.example');
        $this->grant($meena, MemberType::Staff, school: $this->chennai);
        $this->giveRoles($meena, $this->chennai, ['class_teacher']);
    })->call($this);
    $meena = $this->signIn(self::HOST_CHENNAI, 'meena@srividya.example');
    $meena->get('/api/v1/class-subjects')->assertOk()->assertJsonCount(1, 'data');
    $meena->put($url, ['school_class_id' => $ids['six'], 'subjects' => []])->assertForbidden();

    $arun = $this->signIn(self::HOST_COIMBATORE, '9988776655');
    $arun->get('/api/v1/class-subjects')->assertOk()->assertJsonCount(0, 'data');
    $arun->put($url, ['school_class_id' => $ids['six'], 'subjects' => []])->assertNotFound();
    expect(ClassSubject::on('platform')->whereNull('archived_at')->count())->toBe(1);
});
