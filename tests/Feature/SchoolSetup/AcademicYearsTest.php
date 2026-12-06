<?php

use App\Modules\SchoolSetup\Enums\AcademicYearStatus;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\Term;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
| The school's academic years and terms (decision 81).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $this->giveRoles($this->arun, $this->coimbatore, ['principal']);
});

/** Another staff member at Chennai, with only the given roles. */
function chennaiStaff(object $test, string $name, string $email, array $roles): void
{
    (function () use ($name, $email, $roles) {
        $user = $this->makeUser($name, email: $email);
        $this->grant($user, MemberType::Staff, school: $this->chennai);
        $this->giveRoles($user, $this->chennai, $roles);
    })->call($test);
}

/** 2026-27 as a Tamil Nadu matriculation school runs it: June to April, three terms. */
function year2026(array $changes = []): array
{
    return [
        'name' => '2026-27',
        'starts_on' => '2026-06-01',
        'ends_on' => '2027-04-30',
        'terms' => [
            ['name' => 'Term I', 'starts_on' => '2026-06-01', 'ends_on' => '2026-09-30'],
            ['name' => 'Term II', 'starts_on' => '2026-10-03', 'ends_on' => '2026-12-23'],
            ['name' => 'Term III', 'starts_on' => '2027-01-02', 'ends_on' => '2027-04-30'],
        ],
        ...$changes,
    ];
}

it('lets the School Admin add a year with its terms, activate it as the current year, and logs each step', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $added = $priya->post('/api/v1/academic-years', year2026())->assertCreated();
    expect($added->json('data'))->toMatchArray(['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30', 'status' => 'planned', 'is_current' => false])
        ->and(array_column($added->json('data.terms'), 'name'))->toBe(['Term I', 'Term II', 'Term III']);

    $id = $added->json('data.id');
    $priya->post("/api/v1/academic-years/{$id}/activate")->assertOk()
        ->assertJsonPath('data.status', 'active')->assertJsonPath('data.is_current', true);

    // The next year, planned and then active, is not current until someone chooses it.
    $next = $priya->post('/api/v1/academic-years', ['name' => '2027-28', 'starts_on' => '2027-06-01', 'ends_on' => '2028-04-30'])->assertCreated()->json('data.id');
    $priya->post("/api/v1/academic-years/{$next}/activate")->assertOk()->assertJsonPath('data.is_current', false);

    $list = $priya->get('/api/v1/academic-years')->assertOk();
    expect(array_column($list->json('data'), 'name'))->toBe(['2027-28', '2026-27'])
        ->and(array_column($list->json('data'), 'is_current'))->toBe([false, true]);

    $priya->post("/api/v1/academic-years/{$next}/make-current")->assertOk()->assertJsonPath('data.is_current', true);
    $priya->get('/api/v1/academic-years')->assertJsonPath('data.1.is_current', false);

    $events = DB::connection('owner')->table('audit_logs')->where('event', 'like', 'school.academic_year%')->orderBy('id')->get();
    expect($events->pluck('event')->all())->toBe([
        'school.academic_year_added', 'school.academic_year_activated', 'school.academic_year_added', 'school.academic_year_activated', 'school.academic_year_made_current',
    ])->and(json_decode($events[0]->new_values, true)['terms'])->toBe('Term I: 2026-06-01 – 2026-09-30; Term II: 2026-10-03 – 2026-12-23; Term III: 2027-01-02 – 2027-04-30')
        ->and(json_decode($events[4]->old_values, true))->toBe(['current_year' => '2026-27']);
});

it('lets only the Principal close a year, never the current one, and a closed year never changes', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $old = $priya->post('/api/v1/academic-years', year2026())->json('data.id');
    $priya->post("/api/v1/academic-years/{$old}/activate")->assertOk();

    $priya->post("/api/v1/academic-years/{$old}/close")->assertForbidden();

    chennaiStaff($this, 'Saraswathi Venkatesan', 'saraswathi@srividya.example', ['principal']);
    $principal = $this->signIn(self::HOST_CHENNAI, 'saraswathi@srividya.example');
    $principal->post("/api/v1/academic-years/{$old}/close")->assertStatus(422)->assertJsonValidationErrors(['year' => __('school_setup.year_close_current')]);

    $new = $principal->post('/api/v1/academic-years', ['name' => '2027-28', 'starts_on' => '2027-06-01', 'ends_on' => '2028-04-30'])->json('data.id');
    $principal->post("/api/v1/academic-years/{$new}/close")->assertStatus(422)->assertJsonValidationErrors(['year' => __('school_setup.year_not_active', ['name' => '2027-28'])]);
    $principal->post("/api/v1/academic-years/{$new}/activate")->assertOk();
    $principal->post("/api/v1/academic-years/{$new}/make-current")->assertOk();
    $principal->post("/api/v1/academic-years/{$old}/close")->assertOk()->assertJsonPath('data.status', 'closed');
    $principal->post("/api/v1/academic-years/{$old}/activate")->assertStatus(422);
    $principal->post("/api/v1/academic-years/{$old}/make-current")->assertStatus(422);

    $principal->put("/api/v1/academic-years/{$old}", year2026(['name' => '2026-2027']))
        ->assertStatus(422)->assertJsonValidationErrors(['year' => __('school_setup.year_closed')]);

    // The database holds the same line: a closed year, its terms, and deleting any year.
    $this->inSchool($this->chennai, function () {
        $closed = AcademicYear::query()->where('name', '2026-27')->sole();
        expect(fn () => DB::transaction(fn () => $closed->forceFill(['name' => '2026-2027'])->save()))->toThrow(QueryException::class)
            ->and(fn () => DB::transaction(fn () => Term::query()->where('academic_year_id', $closed->id)->update(['name' => 'First term'])))->toThrow(QueryException::class)
            ->and(fn () => DB::transaction(fn () => AcademicYear::query()->where('name', '2027-28')->delete()))->toThrow(QueryException::class)
            ->and(fn () => DB::transaction(fn () => AcademicYear::query()->where('name', '2027-28')->update(['status' => 'planned', 'is_current' => false])))->toThrow(QueryException::class);
    });
    expect(AcademicYear::on('platform')->where('name', '2026-27')->value('status'))->toBe(AcademicYearStatus::Closed);
});

it('refuses overlapping or over-long years, a name used twice, and terms outside the year or overlapping', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->post('/api/v1/academic-years', year2026())->assertCreated();

    $priya->post('/api/v1/academic-years', ['name' => '2027-28', 'starts_on' => '2027-04-01', 'ends_on' => '2028-03-31'])
        ->assertStatus(422)->assertJsonValidationErrors(['starts_on' => __('school_setup.year_overlaps', ['name' => '2026-27'])]);
    $priya->post('/api/v1/academic-years', ['name' => '2026-27 ', 'starts_on' => '2027-06-01', 'ends_on' => '2028-04-30'])
        ->assertStatus(422)->assertJsonValidationErrors(['name' => __('school_setup.year_name_taken')]);
    $priya->post('/api/v1/academic-years', ['name' => '2027-29', 'starts_on' => '2027-06-01', 'ends_on' => '2029-04-30'])
        ->assertStatus(422)->assertJsonValidationErrors(['ends_on' => __('school_setup.year_too_long', ['months' => 18])]);
    $priya->post('/api/v1/academic-years', ['name' => '2027-28', 'starts_on' => '2027-06-01', 'ends_on' => '2027-06-01'])
        ->assertStatus(422)->assertJsonValidationErrors(['ends_on' => __('school_setup.year_ends_before_start')]);

    $terms = fn (array $terms) => ['name' => '2027-28', 'starts_on' => '2027-06-01', 'ends_on' => '2028-04-30', 'terms' => $terms];
    $priya->post('/api/v1/academic-years', $terms([['name' => 'Term I', 'starts_on' => '2027-05-15', 'ends_on' => '2027-09-30']]))
        ->assertStatus(422)->assertJsonValidationErrors(['terms.0.starts_on' => __('school_setup.term_outside_year', ['name' => 'Term I'])]);
    $priya->post('/api/v1/academic-years', $terms([
        ['name' => 'Term II', 'starts_on' => '2027-09-30', 'ends_on' => '2027-12-23'],
        ['name' => 'Term I', 'starts_on' => '2027-06-01', 'ends_on' => '2027-09-30'],
    ]))->assertStatus(422)->assertJsonValidationErrors(['terms.0.starts_on' => __('school_setup.term_overlaps', ['name' => 'Term II', 'other' => 'Term I'])]);
    $priya->post('/api/v1/academic-years', $terms([
        ['name' => 'Term I', 'starts_on' => '2027-06-01', 'ends_on' => '2027-09-30'],
        ['name' => 'term i', 'starts_on' => '2027-10-01', 'ends_on' => '2027-12-23'],
    ]))->assertStatus(422)->assertJsonValidationErrors(['terms.1.name' => __('school_setup.term_name_repeated')]);
    $priya->post('/api/v1/academic-years', $terms([['name' => 'Term I', 'starts_on' => '2027-09-30', 'ends_on' => '2027-06-01']]))
        ->assertStatus(422)->assertJsonValidationErrors(['terms.0.ends_on' => __('school_setup.term_ends_before_start')]);

    expect(AcademicYear::on('platform')->count())->toBe(1);
});

it('removes a term only while the year is planned, and keeps the year\'s terms inside its dates', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $year = $priya->post('/api/v1/academic-years', year2026())->json('data');
    $url = "/api/v1/academic-years/{$year['id']}";
    [$one, $two] = $year['terms'];

    // Planned: two terms instead of three, renamed.
    $two = ['id' => $two['id'], 'name' => 'Term II', 'starts_on' => '2026-10-03', 'ends_on' => '2027-04-30'];
    $saved = $priya->put($url, [...year2026(), 'terms' => [['id' => $one['id'], 'name' => 'Semester 1', 'starts_on' => '2026-06-01', 'ends_on' => '2026-09-30'], $two]])->assertOk();
    expect(array_column($saved->json('data.terms'), 'name'))->toBe(['Semester 1', 'Term II'])
        ->and(Term::on('platform')->count())->toBe(2);

    // Without terms, they stay; a year shortened past a term is refused.
    $priya->put($url, ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-03-31'])
        ->assertStatus(422)->assertJsonValidationErrors(['terms.1.starts_on' => __('school_setup.term_outside_year', ['name' => 'Term II'])]);

    $priya->post("{$url}/activate")->assertOk();
    $priya->put($url, [...year2026(), 'terms' => [['id' => $one['id'], 'name' => 'Semester 1', 'starts_on' => '2026-06-01', 'ends_on' => '2026-09-30']]])
        ->assertStatus(422)->assertJsonValidationErrors(['terms' => __('school_setup.term_remove_after_activation', ['name' => 'Term II'])]);
    // Active: a term can still be renamed or moved, and one added.
    $priya->put($url, [...year2026(), 'terms' => [
        ['id' => $one['id'], 'name' => 'Semester 1', 'starts_on' => '2026-06-01', 'ends_on' => '2026-10-31'],
        [...$two, 'name' => 'Semester 2', 'starts_on' => '2026-11-02', 'ends_on' => '2027-03-31'],
        ['name' => 'Summer camp', 'starts_on' => '2027-04-05', 'ends_on' => '2027-04-30'],
    ]])->assertOk()->assertJsonCount(3, 'data.terms');

    // A term of another year cannot be moved here.
    $other = $priya->post('/api/v1/academic-years', ['name' => '2027-28', 'starts_on' => '2027-06-01', 'ends_on' => '2028-04-30', 'terms' => [['name' => 'Term I', 'starts_on' => '2027-06-01', 'ends_on' => '2027-09-30']]])->json('data');
    $priya->put($url, [...year2026(), 'terms' => [['id' => $other['terms'][0]['id'], 'name' => 'Term I', 'starts_on' => '2026-06-01', 'ends_on' => '2026-09-30']]])
        ->assertStatus(422)->assertJsonValidationErrors(['terms.0.name' => __('school_setup.term_unknown')]);

    $this->inSchool($this->chennai, function () {
        expect(fn () => DB::transaction(fn () => Term::query()->where('name', 'Summer camp')->delete()))->toThrow(QueryException::class)
            ->and(fn () => DB::transaction(fn () => Term::query()->where('name', 'Semester 2')->update(['ends_on' => '2027-05-31'])))->toThrow(QueryException::class);
    });
});

it('keeps each school\'s years to itself, and lets the Vice Principal only look', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $chennai = $priya->post('/api/v1/academic-years', year2026())->json('data.id');

    // Another school may use the same name and dates.
    $arun = $this->signIn(self::HOST_COIMBATORE, '9988776655');
    $arun->get('/api/v1/academic-years')->assertOk()->assertJsonCount(0, 'data');
    $arun->post('/api/v1/academic-years', year2026())->assertCreated();
    $arun->put("/api/v1/academic-years/{$chennai}", year2026(['name' => 'Taken']))->assertNotFound();
    $arun->post("/api/v1/academic-years/{$chennai}/activate")->assertNotFound();
    expect(AcademicYear::on('platform')->where('ulid', $chennai)->value('status'))->toBe(AcademicYearStatus::Planned);

    chennaiStaff($this, 'Karthik Subramanian', 'karthik@srividya.example', ['vice_principal']);
    $karthik = $this->signIn(self::HOST_CHENNAI, 'karthik@srividya.example');
    $karthik->get('/api/v1/academic-years')->assertOk()->assertJsonCount(1, 'data');
    $karthik->post('/api/v1/academic-years', ['name' => '2027-28', 'starts_on' => '2027-06-01', 'ends_on' => '2028-04-30'])->assertForbidden();
    $karthik->post("/api/v1/academic-years/{$chennai}/activate")->assertForbidden();

    // Nobody signed in sees anything.
    $this->browser(self::HOST_CHENNAI)->get('/api/v1/academic-years')->assertUnauthorized();
});
