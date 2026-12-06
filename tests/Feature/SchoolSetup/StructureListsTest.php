<?php

use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\SchoolSetup\Models\Stream;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
| The school's structure lists: classes, streams, shifts, houses and rooms (decision 85, part A).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $this->giveRoles($this->arun, $this->coimbatore, ['principal']);
});

/** Another staff member at Chennai with only the given roles; give roles before signing in. */
function structureStaff(object $test, string $name, string $email, array $roles): void
{
    (function () use ($name, $email, $roles) {
        $user = $this->makeUser($name, email: $email);
        $this->grant($user, MemberType::Staff, school: $this->chennai);
        $this->giveRoles($user, $this->chennai, $roles);
    })->call($test);
}

it('adds the usual classes in one step, each promoted to the next, and leaves the ones the school has', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->post('/api/v1/structure/classes', ['name' => 'UKG', 'code' => 'ukg', 'stage' => 'pre_primary', 'level' => 0])->assertCreated();

    $added = $priya->post('/api/v1/structure/classes/presets', ['from' => 'LKG', 'to' => '12'])->assertCreated();
    expect(array_column($added->json('data'), 'name'))->toBe(['LKG', 'Class 1', 'Class 2', 'Class 3', 'Class 4', 'Class 5', 'Class 6', 'Class 7', 'Class 8', 'Class 9', 'Class 10', 'Class 11', 'Class 12']);

    $list = $priya->get('/api/v1/structure/classes')->assertOk();
    $classes = collect($list->json('data'))->keyBy('code');
    expect(array_column($list->json('data'), 'code'))->toBe(['LKG', 'ukg', '1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12'])
        ->and($classes['LKG']['next_class_name'])->toBe('UKG')
        ->and($classes['5']['next_class_name'])->toBe('Class 6')
        ->and($classes['12']['next_class_id'])->toBeNull()
        ->and($classes['6'])->toMatchArray(['stage' => 'middle', 'level' => 6, 'archived' => false])
        ->and($classes['11']['stage'])->toBe('senior_secondary')
        // The school's own UKG was left as it was, so nothing promotes it yet.
        ->and($classes['ukg']['next_class_id'])->toBeNull()
        ->and(array_column($list->json('meta.presets'), 'code'))->toBe(['PKG', 'LKG', 'UKG', '1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12']);

    // Asked again, nothing is added twice.
    $priya->post('/api/v1/structure/classes/presets', ['from' => 'PKG', 'to' => '2'])->assertCreated()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Pre-KG');
    $priya->post('/api/v1/structure/classes/presets', ['from' => 'LKG', 'to' => '13'])->assertStatus(422)->assertJsonValidationErrors('to');

    expect(DB::connection('owner')->table('audit_logs')->where('event', 'school.class_added')->count())->toBe(15);
});

it('changes a class, keeps names and codes unique, and refuses promotion to itself or an unknown class', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->post('/api/v1/structure/classes/presets', ['from' => '9', 'to' => '12'])->assertCreated();
    $classes = collect($priya->get('/api/v1/structure/classes')->json('data'))->keyBy('code');
    $eleven = $classes['11'];

    $changed = $priya->put("/api/v1/structure/classes/{$eleven['id']}", ['name' => 'Class XI', 'code' => 'XI', 'stage' => 'senior_secondary', 'level' => 11, 'next_class_id' => $classes['12']['id']])->assertOk();
    expect($changed->json('data'))->toMatchArray(['name' => 'Class XI', 'code' => 'XI', 'next_class_name' => 'Class 12']);

    $priya->put("/api/v1/structure/classes/{$eleven['id']}", ['name' => 'class 12', 'code' => 'XI', 'stage' => 'senior_secondary', 'level' => 11])
        ->assertStatus(422)->assertJsonValidationErrors(['name' => __('school_setup.structure.taken.name', ['value' => 'class 12'])]);
    $priya->post('/api/v1/structure/classes', ['name' => 'Class 11 Bridge', 'code' => 'xi', 'stage' => 'senior_secondary', 'level' => 11])
        ->assertStatus(422)->assertJsonValidationErrors(['code' => __('school_setup.structure.taken.code', ['value' => 'xi'])]);
    $priya->put("/api/v1/structure/classes/{$eleven['id']}", ['name' => 'Class XI', 'code' => 'XI', 'stage' => 'senior_secondary', 'level' => 11, 'next_class_id' => $eleven['id']])
        ->assertStatus(422)->assertJsonValidationErrors(['next_class_id' => __('school_setup.structure.next_class_invalid')]);
    $priya->post('/api/v1/structure/classes', ['name' => 'Class 13', 'code' => '13', 'stage' => 'college', 'level' => 13])
        ->assertStatus(422)->assertJsonValidationErrors(['stage', 'level']);

    $log = DB::connection('owner')->table('audit_logs')->where('event', 'school.class_updated')->sole();
    expect(json_decode($log->old_values, true))->toEqual(['name' => 'Class 11', 'code' => '11'])
        ->and(json_decode($log->new_values, true))->toEqual(['name' => 'Class XI', 'code' => 'XI'])
        ->and($log->subject_type)->toBe('school_class');
});

it('archives instead of deleting, refuses a class something is promoted to, and brings one back only while its name is free', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->post('/api/v1/structure/classes/presets', ['from' => 'LKG', 'to' => '1'])->assertCreated();
    $classes = collect($priya->get('/api/v1/structure/classes')->json('data'))->keyBy('code');

    $priya->post("/api/v1/structure/classes/{$classes['UKG']['id']}/archive")
        ->assertStatus(422)->assertJsonValidationErrors(['item' => __('school_setup.structure.class_promotes_here', ['class' => 'LKG'])]);
    $priya->post("/api/v1/structure/classes/{$classes['LKG']['id']}/archive")->assertOk()->assertJsonPath('data.archived', true);
    $priya->put("/api/v1/structure/classes/{$classes['LKG']['id']}", ['name' => 'Lower KG', 'code' => 'LKG', 'stage' => 'pre_primary', 'level' => -1])
        ->assertStatus(422)->assertJsonValidationErrors(['item' => __('school_setup.structure.archived')]);

    // An archived class's name and code are free again; then the old one cannot come back.
    $priya->post('/api/v1/structure/classes', ['name' => 'LKG', 'code' => 'LKG', 'stage' => 'pre_primary', 'level' => -1])->assertCreated();
    $priya->post("/api/v1/structure/classes/{$classes['LKG']['id']}/restore")
        ->assertStatus(422)->assertJsonValidationErrors(['name' => __('school_setup.structure.taken.name', ['value' => 'LKG'])]);

    expect(collect($priya->get('/api/v1/structure/classes')->json('data'))->where('archived', true)->pluck('name')->all())->toBe(['LKG']);
    expect(DB::connection('owner')->table('audit_logs')->where('event', 'school.class_archived')->count())->toBe(1);

    // Nothing in these lists is ever deleted, not even by the database's own role for the app.
    $this->inSchool($this->chennai, function () {
        expect(fn () => DB::transaction(fn () => SchoolClass::query()->where('code', 'UKG')->delete()))->toThrow(QueryException::class)
            ->and(fn () => DB::transaction(fn () => SchoolClass::query()->where('code', '1')->update(['next_class_id' => SchoolClass::query()->where('code', '1')->value('id')])))->toThrow(QueryException::class);
    });
});

it('keeps streams, shifts, houses and rooms with their own rules', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $priya->post('/api/v1/structure/streams', ['name' => 'Science', 'code' => 'SCI'])->assertCreated();
    $priya->post('/api/v1/structure/streams', ['name' => ' science ', 'code' => null])
        ->assertStatus(422)->assertJsonValidationErrors(['name' => __('school_setup.structure.taken.name', ['value' => 'science'])]);
    $priya->post('/api/v1/structure/streams', ['name' => 'Commerce'])->assertCreated()->assertJsonPath('data.code', null);

    $priya->post('/api/v1/structure/shifts', ['name' => 'Afternoon', 'starts_at' => '12:30', 'ends_at' => '17:00'])->assertCreated();
    $priya->post('/api/v1/structure/shifts', ['name' => 'Morning', 'starts_at' => '07:45', 'ends_at' => '12:15', 'attendance_cutoff_at' => '08:30'])
        ->assertCreated()->assertJsonPath('data.attendance_cutoff_at', '08:30');
    $priya->post('/api/v1/structure/shifts', ['name' => 'Evening', 'starts_at' => '17:00', 'ends_at' => '16:00'])
        ->assertStatus(422)->assertJsonValidationErrors(['ends_at' => __('school_setup.structure.shift_ends_before_start')]);
    $priya->post('/api/v1/structure/shifts', ['name' => 'Evening', 'starts_at' => '15:00', 'ends_at' => '18:00', 'attendance_cutoff_at' => '14:00'])
        ->assertStatus(422)->assertJsonValidationErrors(['attendance_cutoff_at' => __('school_setup.structure.cutoff_outside_shift')]);
    expect(array_column($priya->get('/api/v1/structure/shifts')->json('data'), 'name'))->toBe(['Morning', 'Afternoon']);

    $priya->post('/api/v1/structure/houses', ['name' => 'Bharathi', 'colour' => '#D32F2F'])->assertCreated()->assertJsonPath('data.colour', '#d32f2f');
    $priya->post('/api/v1/structure/houses', ['name' => 'Tagore', 'colour' => 'blue'])
        ->assertStatus(422)->assertJsonValidationErrors(['colour' => __('school_setup.structure.colour_invalid')]);

    foreach (['Room 10', 'Room 2', 'Physics Lab', 'Assembly Hall'] as $name) {
        $kind = str_contains($name, 'Lab') ? 'lab' : (str_contains($name, 'Hall') ? 'hall' : 'classroom');
        $priya->post('/api/v1/structure/rooms', ['name' => $name, 'kind' => $kind, 'capacity' => 40])->assertCreated();
    }
    $priya->post('/api/v1/structure/rooms', ['name' => 'Staff Room', 'kind' => 'office'])->assertStatus(422)->assertJsonValidationErrors('kind');
    $priya->post('/api/v1/structure/rooms', ['name' => 'Ground', 'kind' => 'hall', 'capacity' => 0])->assertStatus(422)->assertJsonValidationErrors('capacity');
    expect(array_column($priya->get('/api/v1/structure/rooms')->json('data'), 'name'))->toBe(['Assembly Hall', 'Physics Lab', 'Room 2', 'Room 10']);

    // A name may be used in two lists; the lists are only those that exist.
    $priya->post('/api/v1/structure/houses', ['name' => 'Science', 'colour' => '#1976d2'])->assertCreated();
    $priya->get('/api/v1/structure/sections')->assertNotFound();
});

it('lets the Vice Principal add but not archive, a class teacher only look, and keeps each school to itself', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $science = $priya->post('/api/v1/structure/streams', ['name' => 'Science'])->json('data.id');

    structureStaff($this, 'Karthik Subramanian', 'karthik@srividya.example', ['vice_principal']);
    structureStaff($this, 'Meena Rajendran', 'meena@srividya.example', ['class_teacher']);

    $karthik = $this->signIn(self::HOST_CHENNAI, 'karthik@srividya.example');
    $karthik->post('/api/v1/structure/streams', ['name' => 'Humanities'])->assertCreated();
    $karthik->put("/api/v1/structure/streams/{$science}", ['name' => 'Science', 'code' => 'SCI'])->assertOk();
    $karthik->post("/api/v1/structure/streams/{$science}/archive")->assertForbidden();

    $meena = $this->signIn(self::HOST_CHENNAI, 'meena@srividya.example');
    $meena->get('/api/v1/structure/streams')->assertOk()->assertJsonCount(2, 'data');
    $meena->post('/api/v1/structure/streams', ['name' => 'Commerce'])->assertForbidden();
    $meena->post('/api/v1/structure/classes/presets', ['from' => '1', 'to' => '5'])->assertForbidden();

    $arun = $this->signIn(self::HOST_COIMBATORE, '9988776655');
    $arun->get('/api/v1/structure/streams')->assertOk()->assertJsonCount(0, 'data');
    $arun->post('/api/v1/structure/streams', ['name' => 'Science'])->assertCreated();
    $arun->put("/api/v1/structure/streams/{$science}", ['name' => 'Taken'])->assertNotFound();
    $arun->post("/api/v1/structure/streams/{$science}/archive")->assertNotFound();
    expect(Stream::on('platform')->where('ulid', $science)->value('name'))->toBe('Science');

    $this->browser(self::HOST_CHENNAI)->get('/api/v1/structure/streams')->assertUnauthorized();
});
