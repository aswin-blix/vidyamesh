<?php

use App\Modules\SchoolSetup\Models\Section;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
| The sections of each academic year (decision 85, part B).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $this->giveRoles($this->arun, $this->coimbatore, ['principal']);
});

/**
 * Chennai's lists through the API: Classes 6, 11 and 12, two streams, two shifts, two rooms and
 * the year 2026-27, active. Returns their public IDs by a short name.
 */
function sectionSetup(object $browser): array
{
    $browser->post('/api/v1/structure/classes/presets', ['from' => '6', 'to' => '6'])->assertCreated();
    $browser->post('/api/v1/structure/classes/presets', ['from' => '11', 'to' => '12'])->assertCreated();
    $classes = collect($browser->get('/api/v1/structure/classes')->json('data'))->pluck('id', 'code');
    $id = fn (string $list, array $item) => $browser->post("/api/v1/structure/{$list}", $item)->assertCreated()->json('data.id');
    $year = $browser->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $browser->post("/api/v1/academic-years/{$year}/activate")->assertOk();

    return [
        'six' => $classes['6'], 'eleven' => $classes['11'], 'twelve' => $classes['12'],
        'science' => $id('streams', ['name' => 'Science']), 'commerce' => $id('streams', ['name' => 'Commerce']),
        'morning' => $id('shifts', ['name' => 'Morning', 'starts_at' => '07:30', 'ends_at' => '12:30']),
        'afternoon' => $id('shifts', ['name' => 'Afternoon', 'starts_at' => '12:45', 'ends_at' => '17:15']),
        'room101' => $id('rooms', ['name' => 'Room 101', 'kind' => 'classroom', 'capacity' => 40]),
        'lab' => $id('rooms', ['name' => 'Physics Lab', 'kind' => 'lab']),
        'year' => $year,
    ];
}

/** Another staff member at Chennai with only the given roles; give roles before signing in. */
function sectionStaff(object $test, string $name, string $email, array $roles): void
{
    (function () use ($name, $email, $roles) {
        $user = $this->makeUser($name, email: $email);
        $this->grant($user, MemberType::Staff, school: $this->chennai);
        $this->giveRoles($user, $this->chennai, $roles);
    })->call($test);
}

it('adds several sections of a class at once, lists them in class order, and logs each', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = sectionSetup($priya);
    $url = "/api/v1/academic-years/{$ids['year']}/sections";

    $added = $priya->post($url, ['school_class_id' => $ids['six'], 'names' => 'A, B ,C', 'shift_id' => $ids['morning'], 'medium' => 'en', 'capacity' => 40])->assertCreated();
    expect(array_column($added->json('data'), 'label'))->toBe(['Class 6 A', 'Class 6 B', 'Class 6 C'])
        ->and($added->json('data.0'))->toMatchArray(['medium' => 'en', 'capacity' => 40, 'archived' => false])
        ->and($added->json('data.0.shift.name'))->toBe('Morning');

    $priya->post($url, ['school_class_id' => $ids['twelve'], 'names' => ['A'], 'stream_id' => $ids['science'], 'medium' => 'en'])->assertCreated();
    $priya->post($url, ['school_class_id' => $ids['eleven'], 'names' => ['A'], 'stream_id' => $ids['commerce'], 'medium' => 'en'])->assertCreated();
    // The same name in another stream of the same class is another section.
    $priya->post($url, ['school_class_id' => $ids['eleven'], 'names' => ['A'], 'stream_id' => $ids['science'], 'medium' => 'ta'])->assertCreated();

    $list = $priya->get('/api/v1/sections')->assertOk();
    expect(array_column($list->json('data'), 'label'))->toBe(['Class 6 A', 'Class 6 B', 'Class 6 C', 'Class 11 Commerce A', 'Class 11 Science A', 'Class 12 Science A'])
        ->and($list->json('meta.mediums'))->toContain('en', 'ta', 'hi')
        ->and($list->json('meta.year'))->toBe($ids['year'])
        ->and(array_column($list->json('meta.years'), 'name'))->toBe(['2026-27']);

    $log = DB::connection('owner')->table('audit_logs')->where('event', 'school.section_added')->orderBy('id')->get();
    expect($log)->toHaveCount(6)
        ->and($log[0]->subject_label)->toBe('Class 6 A of 2026-27')
        ->and(json_decode($log[0]->new_values, true))->toEqual(['name' => 'A', 'shift' => 'Morning', 'medium' => 'en', 'capacity' => 40]);
});

it('refuses a name used twice, a stream below the senior classes, and a room two sections share in one shift', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = sectionSetup($priya);
    $url = "/api/v1/academic-years/{$ids['year']}/sections";
    $six = ['school_class_id' => $ids['six'], 'medium' => 'en'];

    $priya->post($url, [...$six, 'names' => ['A'], 'shift_id' => $ids['morning'], 'room_id' => $ids['room101']])->assertCreated();
    $priya->post($url, [...$six, 'names' => ['B', 'a']])
        ->assertStatus(422)->assertJsonValidationErrors(['names.1' => __('school_setup.sections.name_taken', ['section' => 'Class 6 A'])]);
    $priya->post($url, [...$six, 'names' => ['B', 'b']])->assertStatus(422)->assertJsonValidationErrors(['names.1' => __('school_setup.sections.name_repeated')]);
    $priya->post($url, [...$six, 'names' => ['B'], 'stream_id' => $ids['science']])
        ->assertStatus(422)->assertJsonValidationErrors(['stream_id' => __('school_setup.sections.stream_senior_only')]);
    $priya->post($url, [...$six, 'names' => ['B'], 'shift_id' => $ids['morning'], 'room_id' => $ids['room101']])
        ->assertStatus(422)->assertJsonValidationErrors(['room_id' => __('school_setup.sections.room_taken', ['section' => 'Class 6 A'])]);
    $priya->post($url, [...$six, 'names' => ['B', 'C'], 'room_id' => $ids['lab']])
        ->assertStatus(422)->assertJsonValidationErrors(['room_id' => __('school_setup.sections.room_one_at_a_time')]);
    $priya->post($url, [...$six, 'names' => ['B'], 'medium' => 'fr'])->assertStatus(422)->assertJsonValidationErrors('medium');

    // The afternoon shift may use the same room.
    $priya->post($url, [...$six, 'names' => ['B'], 'shift_id' => $ids['afternoon'], 'room_id' => $ids['room101']])->assertCreated();
    expect(Section::on('platform')->count())->toBe(2);
});

it('changes a section but not its class, and archives one so its name and room are free', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = sectionSetup($priya);
    $a = $priya->post("/api/v1/academic-years/{$ids['year']}/sections", ['school_class_id' => $ids['six'], 'names' => ['A'], 'medium' => 'en', 'room_id' => $ids['room101']])->json('data.0.id');

    $priya->put("/api/v1/sections/{$a}", ['school_class_id' => $ids['eleven'], 'name' => 'Rose', 'medium' => 'ta', 'capacity' => 35, 'room_id' => $ids['room101']])
        ->assertOk()->assertJsonPath('data.label', 'Class 6 Rose')->assertJsonPath('data.capacity', 35);
    $log = DB::connection('owner')->table('audit_logs')->where('event', 'school.section_updated')->sole();
    expect(json_decode($log->old_values, true))->toEqual(['name' => 'A', 'medium' => 'en', 'capacity' => null]);

    // A room a section uses is not archived; once the section is archived, it can be.
    $priya->post("/api/v1/structure/rooms/{$ids['room101']}/archive")
        ->assertStatus(422)->assertJsonValidationErrors(['item' => __('school_setup.sections.in_use', ['section' => 'Class 6 Rose', 'year' => '2026-27'])]);
    $priya->post("/api/v1/sections/{$a}/archive")->assertOk()->assertJsonPath('data.archived', true);
    $priya->put("/api/v1/sections/{$a}", ['name' => 'Lily', 'medium' => 'en'])->assertStatus(422)->assertJsonValidationErrors(['section' => __('school_setup.structure.archived')]);

    $priya->post("/api/v1/academic-years/{$ids['year']}/sections", ['school_class_id' => $ids['six'], 'names' => ['Rose'], 'medium' => 'en'])->assertCreated();
    $priya->post("/api/v1/sections/{$a}/restore")->assertStatus(422)->assertJsonValidationErrors(['name' => __('school_setup.sections.name_taken', ['section' => 'Class 6 Rose'])]);
    $priya->post("/api/v1/structure/rooms/{$ids['room101']}/archive")->assertOk();

    $this->inSchool($this->chennai, function () {
        expect(fn () => DB::transaction(fn () => Section::query()->where('name', 'Rose')->delete()))->toThrow(QueryException::class)
            ->and(fn () => DB::transaction(fn () => Section::query()->where('name', 'Rose')->update(['school_class_id' => DB::raw('school_class_id + 1')])))->toThrow(QueryException::class);
    });
});

it('copies last year\'s sections into the new year, and a closed year\'s sections never change', function () {
    $this->giveRoles($this->priya, $this->chennai, ['principal']);
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = sectionSetup($priya);
    $old = $ids['year'];
    $url = fn (string $year) => "/api/v1/academic-years/{$year}/sections";
    $priya->post($url($old), ['school_class_id' => $ids['six'], 'names' => ['A'], 'shift_id' => $ids['morning'], 'medium' => 'en', 'capacity' => 40, 'room_id' => $ids['room101']])->assertCreated();
    $priya->post($url($old), ['school_class_id' => $ids['six'], 'names' => ['B'], 'shift_id' => $ids['morning'], 'medium' => 'ta', 'room_id' => $ids['lab']])->assertCreated();
    $priya->post($url($old), ['school_class_id' => $ids['eleven'], 'names' => ['A'], 'stream_id' => $ids['commerce'], 'medium' => 'en'])->assertCreated();

    $new = $priya->post('/api/v1/academic-years', ['name' => '2027-28', 'starts_on' => '2027-06-01', 'ends_on' => '2028-04-30'])->json('data.id');
    // The new year already has 6-A, and the lab is taken in the morning; Commerce is archived.
    $priya->post($url($new), ['school_class_id' => $ids['six'], 'names' => ['A'], 'medium' => 'en'])->assertCreated();
    $priya->post($url($new), ['school_class_id' => $ids['twelve'], 'names' => ['A'], 'shift_id' => $ids['morning'], 'medium' => 'en', 'room_id' => $ids['lab']])->assertCreated();
    $priya->post("/api/v1/structure/streams/{$ids['commerce']}/archive")
        ->assertStatus(422)->assertJsonValidationErrors(['item' => __('school_setup.sections.in_use', ['section' => 'Class 11 Commerce A', 'year' => '2026-27'])]);

    $priya->post("{$url($new)}/copy", ['from' => $old])->assertOk()->assertJson(['data' => ['added' => 2, 'skipped' => 1]]);
    $copied = collect($priya->get("/api/v1/sections?year={$new}")->json('data'))->keyBy('label');
    expect($copied->keys()->all())->toBe(['Class 6 A', 'Class 6 B', 'Class 11 Commerce A', 'Class 12 A'])
        ->and($copied['Class 6 B'])->toMatchArray(['medium' => 'ta', 'room' => null])
        ->and($copied['Class 6 A']['room'])->toBeNull();
    $priya->post("{$url($new)}/copy", ['from' => $new])->assertStatus(422)->assertJsonValidationErrors(['from' => __('school_setup.sections.copy_same_year')]);

    // Close 2026-27: its sections are fixed, and what only they used can be archived.
    $priya->post("/api/v1/academic-years/{$new}/activate")->assertOk();
    $priya->post("/api/v1/academic-years/{$new}/make-current")->assertOk();
    $priya->post("/api/v1/academic-years/{$old}/close")->assertOk();
    $oldA = collect($priya->get("/api/v1/sections?year={$old}")->json('data'))->firstWhere('label', 'Class 6 A')['id'];
    $priya->put("/api/v1/sections/{$oldA}", ['name' => 'A', 'medium' => 'hi'])->assertStatus(422)->assertJsonValidationErrors(['year' => __('school_setup.year_closed')]);
    $priya->post("/api/v1/sections/{$oldA}/archive")->assertStatus(422);
    $priya->post($url($old), ['school_class_id' => $ids['six'], 'names' => ['D'], 'medium' => 'en'])->assertStatus(422);
    $priya->post("/api/v1/structure/rooms/{$ids['room101']}/archive")->assertOk();

    $this->inSchool($this->chennai, function () use ($oldA) {
        expect(fn () => DB::transaction(fn () => Section::query()->where('ulid', $oldA)->update(['medium' => 'hi'])))->toThrow(QueryException::class);
    });
    expect(DB::connection('owner')->table('audit_logs')->where('event', 'school.sections_copied')->value('new_values'))->toBe('{"from": "2026-27", "added": 2, "skipped": 1}');
});

it('lets the Vice Principal add but not archive, a class teacher only look, and keeps each school to itself', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = sectionSetup($priya);
    $url = "/api/v1/academic-years/{$ids['year']}/sections";
    $a = $priya->post($url, ['school_class_id' => $ids['six'], 'names' => ['A'], 'medium' => 'en'])->json('data.0.id');

    sectionStaff($this, 'Karthik Subramanian', 'karthik@srividya.example', ['vice_principal']);
    sectionStaff($this, 'Meena Rajendran', 'meena@srividya.example', ['class_teacher']);

    $karthik = $this->signIn(self::HOST_CHENNAI, 'karthik@srividya.example');
    $karthik->post($url, ['school_class_id' => $ids['six'], 'names' => ['B'], 'medium' => 'en'])->assertCreated();
    $karthik->post("/api/v1/sections/{$a}/archive")->assertForbidden();

    $meena = $this->signIn(self::HOST_CHENNAI, 'meena@srividya.example');
    $meena->get('/api/v1/sections')->assertOk()->assertJsonCount(2, 'data');
    $meena->put("/api/v1/sections/{$a}", ['name' => 'Z', 'medium' => 'en'])->assertForbidden();

    $arun = $this->signIn(self::HOST_COIMBATORE, '9988776655');
    $arun->get('/api/v1/sections')->assertOk()->assertJsonCount(0, 'data');
    $arun->get("/api/v1/sections?year={$ids['year']}")->assertNotFound();
    $arun->put("/api/v1/sections/{$a}", ['name' => 'Z', 'medium' => 'en'])->assertNotFound();
    expect(Section::on('platform')->where('ulid', $a)->value('name'))->toBe('A');
});
