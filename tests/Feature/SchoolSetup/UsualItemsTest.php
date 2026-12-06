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

    $streams = collect($priya->get('/api/v1/structure/streams')->assertOk()->json('meta.usual.0.items'))->keyBy('key');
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
    $subjects = collect($priya->get('/api/v1/structure/subjects')->json('meta.usual.0.items'))->keyBy('key');
    expect($subjects)->toHaveCount(31)
        ->and($subjects['mathematics']['taken'])->toBeTrue()
        ->and($subjects['tamil'])->toMatchArray(['name' => 'Tamil', 'code' => 'TAM', 'kind' => 'language', 'taken' => false]);
    $added = $priya->post('/api/v1/structure/subjects/usual', ['keys' => ['mathematics', 'english', 'tamil', 'physical_education']])->assertCreated();
    expect(array_column($added->json('data'), 'name'))->toBe(['English', 'Tamil', 'Physical Education'])
        ->and($added->json('data.2.kind'))->toBe('co_scholastic');

    // Only the list's own keys, and only lists that have usual items.
    $priya->post('/api/v1/structure/streams/usual', ['keys' => ['tamil']])->assertStatus(422)->assertJsonValidationErrors('keys.0');
    $priya->post('/api/v1/structure/streams/usual', ['keys' => []])->assertStatus(422)->assertJsonValidationErrors('keys');
    $priya->post('/api/v1/structure/streams/usual', ['set' => 'cbse', 'keys' => ['science']])->assertStatus(422)->assertJsonValidationErrors('set');
    // Rooms have no usual items (a numbered run instead): the address is not one.
    $priya->post('/api/v1/structure/rooms/usual', ['keys' => ['room']])->assertStatus(405);
    expect($priya->get('/api/v1/structure/rooms')->json('meta'))->toBe([]);

    // Each is audited as if added by hand.
    $events = DB::connection('owner')->table('audit_logs')->whereIn('event', ['school.stream_added', 'school.house_added', 'school.subject_added'])->count();
    expect($events)->toBe(1 + 2 + 2 + 1 + 3);
});

it('offers common school timings as shifts, with the attendance cut-off left to the school', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $sets = $priya->get('/api/v1/structure/shifts')->assertOk()->json('meta.usual');
    expect(array_column($sets, 'key'))->toBe(['general'])
        ->and(array_column($sets[0]['items'], 'name'))->toBe(['Regular', 'Full day', 'Early', 'Kindergarten', 'Morning', 'Afternoon']);

    $added = $priya->post('/api/v1/structure/shifts/usual', ['keys' => ['regular', 'full_day']])->assertCreated();
    expect($added->json('data'))->toHaveCount(2)
        ->and($added->json('data.0'))->toMatchArray(['name' => 'Regular', 'starts_at' => '09:00', 'ends_at' => '15:30', 'attendance_cutoff_at' => null])
        ->and($added->json('data.1'))->toMatchArray(['name' => 'Full day', 'starts_at' => '09:00', 'ends_at' => '16:20'])
        ->and($added->json('meta'))->toBe(['added' => 2, 'filled' => 0]);
});

it('adds CBSE subjects with their codes, and gives a subject of the same name the board code it lacks', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->post('/api/v1/structure/subjects', ['name' => 'Tamil', 'code' => 'TAM', 'kind' => 'language', 'name_local' => 'தமிழ்'])->assertCreated();
    $priya->post('/api/v1/structure/subjects', ['name' => 'Physics', 'code' => 'PHY', 'board_code' => '042', 'kind' => 'scholastic'])->assertCreated();
    // Someone else's subject already has the short code CA.
    $priya->post('/api/v1/structure/subjects', ['name' => 'Craft', 'code' => 'CA', 'kind' => 'co_scholastic'])->assertCreated();

    $sets = collect($priya->get('/api/v1/structure/subjects')->json('meta.usual'))->keyBy('key');
    $cbse = collect($sets['cbse']['items'])->keyBy('key');
    expect($sets->keys()->all())->toBe(['general', 'cbse'])
        ->and($cbse['cbse_english_ll'])->toMatchArray(['name' => 'English Language and Literature', 'board_code' => '184', 'stage' => 'secondary', 'taken' => false, 'fills' => false])
        ->and($cbse['cbse_english_core'])->toMatchArray(['board_code' => '301', 'stage' => 'senior_secondary'])
        ->and($cbse['cbse_tamil'])->toMatchArray(['board_code' => '006', 'taken' => false, 'fills' => true])
        ->and($cbse['cbse_physics'])->toMatchArray(['taken' => true, 'fills' => false])
        ->and($cbse['cbse_computer_applications']['taken'])->toBeTrue();

    $done = $priya->post('/api/v1/structure/subjects/usual', ['set' => 'cbse', 'keys' => ['cbse_english_ll', 'cbse_tamil', 'cbse_maths_standard', 'cbse_physics', 'cbse_computer_applications']])->assertCreated();
    expect($done->json('meta'))->toBe(['added' => 2, 'filled' => 1])
        ->and(array_column($done->json('data'), 'name'))->toBe(['English Language and Literature', 'Mathematics Standard', 'Tamil'])
        // Only the board code is filled in; the school's own name in Tamil stays.
        ->and($done->json('data.2'))->toMatchArray(['code' => 'TAM', 'board_code' => '006', 'name_local' => 'தமிழ்']);

    $log = DB::connection('owner')->table('audit_logs')->where('event', 'school.subject_updated')->sole();
    expect(json_decode($log->new_values, true))->toEqual(['board_code' => '006']);

    // A general key is not a CBSE one.
    $priya->post('/api/v1/structure/subjects/usual', ['set' => 'cbse', 'keys' => ['english']])->assertStatus(422)->assertJsonValidationErrors('keys.0');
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
