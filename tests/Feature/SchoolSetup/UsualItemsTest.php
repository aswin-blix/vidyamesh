<?php

use App\Platform\Identity\Enums\MemberType;
use Illuminate\Support\Facades\DB;

/*
| One-step presets beside "Add the usual classes" (decision 91): the usual streams, houses and
| subjects, a numbered run of rooms, and the holidays of the same date every year.
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin', 'principal']);
});

it('offers the usual streams, houses and subjects, marks those the school has, and adds only the ticked ones', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->post('/api/v1/structure/streams', ['name' => 'science', 'code' => 'S'])->assertCreated();
    $priya->post('/api/v1/structure/subjects', ['name' => 'Maths', 'code' => 'mat', 'kind' => 'scholastic'])->assertCreated();

    $streams = collect($priya->get('/api/v1/structure/streams')->assertOk()->json('meta.usual'))->keyBy('key');
    expect($streams->keys()->all())->toBe(['science', 'commerce', 'humanities', 'vocational'])
        ->and($streams['science']['taken'])->toBeTrue()
        ->and($streams['commerce'])->toMatchArray(['name' => 'Commerce', 'code' => 'COM', 'taken' => false]);

    // Science is already there by name; only Commerce and Humanities are added.
    $added = $priya->post('/api/v1/structure/streams/usual', ['keys' => ['science', 'commerce', 'humanities']])->assertCreated();
    expect(array_column($added->json('data'), 'name'))->toBe(['Commerce', 'Humanities']);
    $priya->post('/api/v1/structure/streams/usual', ['keys' => ['commerce']])->assertCreated()->assertJsonCount(0, 'data');

    $houses = $priya->post('/api/v1/structure/houses/usual', ['keys' => ['tagore', 'raman']])->assertCreated();
    expect($houses->json('data'))->toHaveCount(2)
        ->and($houses->json('data.0'))->toMatchArray(['name' => 'Tagore', 'colour' => '#6a1b9a']);

    // The school's own "Maths" has the code MAT, so the usual Mathematics is taken by its code.
    $subjects = collect($priya->get('/api/v1/structure/subjects')->json('meta.usual'))->keyBy('key');
    expect($subjects)->toHaveCount(31)
        ->and($subjects['mathematics']['taken'])->toBeTrue()
        ->and($subjects['tamil'])->toMatchArray(['name' => 'Tamil', 'code' => 'TAM', 'kind' => 'language', 'taken' => false]);
    $added = $priya->post('/api/v1/structure/subjects/usual', ['keys' => ['mathematics', 'english', 'tamil', 'physical_education']])->assertCreated();
    expect(array_column($added->json('data'), 'name'))->toBe(['English', 'Tamil', 'Physical Education'])
        ->and($added->json('data.2.kind'))->toBe('co_scholastic');

    // Only the list's own keys, and only lists that have usual items.
    $priya->post('/api/v1/structure/streams/usual', ['keys' => ['tamil']])->assertStatus(422)->assertJsonValidationErrors('keys.0');
    $priya->post('/api/v1/structure/streams/usual', ['keys' => []])->assertStatus(422)->assertJsonValidationErrors('keys');
    // Shifts have no usual items: the address is not one.
    $priya->post('/api/v1/structure/shifts/usual', ['keys' => ['morning']])->assertStatus(405);
    expect($priya->get('/api/v1/structure/shifts')->json('meta'))->toBe([]);

    // Each is audited as if added by hand.
    $events = DB::connection('owner')->table('audit_logs')->whereIn('event', ['school.stream_added', 'school.house_added', 'school.subject_added'])->count();
    expect($events)->toBe(1 + 2 + 2 + 1 + 3);
});

it('adds a numbered run of rooms, skips the names the school has, and refuses more than fifty', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->post('/api/v1/structure/rooms', ['name' => 'room 103', 'kind' => 'classroom'])->assertCreated();

    $added = $priya->post('/api/v1/structure/rooms/numbered', ['pattern' => 'Room #', 'from' => 105, 'to' => 101, 'kind' => 'classroom', 'capacity' => 40])->assertCreated();
    expect(array_column($added->json('data'), 'name'))->toBe(['Room 101', 'Room 102', 'Room 104', 'Room 105'])
        ->and($added->json('data.0'))->toMatchArray(['kind' => 'classroom', 'capacity' => 40]);

    $labs = $priya->post('/api/v1/structure/rooms/numbered', ['pattern' => '#', 'from' => 1, 'to' => 2, 'kind' => 'lab', 'capacity' => null])->assertCreated();
    expect(array_column($labs->json('data'), 'name'))->toBe(['1', '2']);

    $priya->post('/api/v1/structure/rooms/numbered', ['pattern' => 'Room #', 'from' => 1, 'to' => 51, 'kind' => 'classroom'])
        ->assertStatus(422)->assertJsonValidationErrors(['to' => __('school_setup.structure.too_many_rooms', ['max' => 50])]);
    $priya->post('/api/v1/structure/rooms/numbered', ['pattern' => 'Room #', 'from' => 1, 'to' => 2, 'kind' => 'garage'])
        ->assertStatus(422)->assertJsonValidationErrors('kind');
    $priya->post('/api/v1/structure/rooms/numbered', ['pattern' => 'Room', 'from' => 1, 'to' => 2, 'kind' => 'classroom'])
        ->assertStatus(422)->assertJsonValidationErrors(['pattern' => __('school_setup.structure.room_pattern')]);

    expect(DB::connection('owner')->table('audit_logs')->where('event', 'school.room_added')->count())->toBe(1 + 4 + 2);
});

it('offers the holidays of the same date every year inside the year, and adds the ticked ones once', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $year = $priya->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-03-31', 'terms' => [
        ['name' => 'Term I', 'starts_on' => '2026-06-01', 'ends_on' => '2026-12-31'],
        ['name' => 'Term II', 'starts_on' => '2027-01-01', 'ends_on' => '2027-03-31'],
    ]])->assertCreated()->json('data.id');
    $priya->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    // The school marked 2 October already, under its own title.
    $priya->post("/api/v1/academic-years/{$year}/calendar", ['kind' => 'holiday', 'title' => 'Gandhi Jayanthi', 'starts_on' => '2026-10-02'])->assertCreated();

    $offered = collect($priya->get("/api/v1/calendar?year={$year}")->assertOk()->json('meta.usual_holidays'));
    // Tamil New Year and May Day fall before June, so they are not offered.
    expect($offered->pluck('date', 'title')->all())->toBe([
        'Independence Day' => '2026-08-15', 'Gandhi Jayanti' => '2026-10-02', 'Christmas' => '2026-12-25', 'Republic Day' => '2027-01-26',
    ])->and($offered->pluck('taken', 'title')->all())->toBe(['Independence Day' => false, 'Gandhi Jayanti' => true, 'Christmas' => false, 'Republic Day' => false]);

    $added = $priya->post("/api/v1/academic-years/{$year}/calendar/usual-holidays", ['keys' => $offered->pluck('key')->all()])->assertCreated();
    expect(array_column($added->json('data'), 'title'))->toBe(['Independence Day', 'Christmas', 'Republic Day'])
        ->and($added->json('data.0'))->toMatchArray(['kind' => 'holiday', 'starts_on' => '2026-08-15', 'ends_on' => '2026-08-15', 'classes' => null]);

    // Again: nothing twice. A key of another year is ignored.
    $priya->post("/api/v1/academic-years/{$year}/calendar/usual-holidays", ['keys' => [...$offered->pluck('key')->all(), 'may_day_2026']])->assertCreated()->assertJsonCount(0, 'data');
    expect(DB::connection('owner')->table('audit_logs')->where('event', 'school.calendar_entry_added')->count())->toBe(4);

    // Nothing is added to a year that is closed: the calendar's own rule.
    DB::connection('owner')->table('academic_years')->where('ulid', $year)->update(['status' => 'closed', 'is_current' => false]);
    $priya->post("/api/v1/academic-years/{$year}/calendar/usual-holidays", ['keys' => ['christmas_2026']])->assertStatus(422);
});

it('lets only those who manage the structure and the calendar add the usual items', function () {
    $clerk = $this->makeUser('Revathi Sundaram', email: 'revathi.accounts@srividya.example');
    $this->grant($clerk, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($clerk, $this->chennai, ['accountant']);
    $browser = $this->signIn(self::HOST_CHENNAI, 'revathi.accounts@srividya.example');

    $browser->post('/api/v1/structure/streams/usual', ['keys' => ['science']])->assertForbidden();
    $browser->post('/api/v1/structure/rooms/numbered', ['pattern' => 'Room #', 'from' => 1, 'to' => 2, 'kind' => 'classroom'])->assertForbidden();
    $browser->post('/api/v1/academic-years/01ARZ3NDEKTSV4RRFFQ69G5FAV/calendar/usual-holidays', ['keys' => ['christmas_2026']])->assertForbidden();
});
