<?php

use App\Modules\SchoolSetup\Models\CalendarEntry;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
| The school calendar of each academic year (decisions 85 and 89, part E).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin', 'principal']);
});

/**
 * Chennai's June 2026 as a short year, active, in two terms, with Classes 9 and 10. 1 June 2026 is
 * a Monday: Sundays fall on the 7th, 14th, 21st and 28th, Saturdays on the 6th, 13th, 20th and 27th.
 */
function calendarSetup(object $browser): array
{
    $year = $browser->post('/api/v1/academic-years', ['name' => 'June 2026', 'starts_on' => '2026-06-01', 'ends_on' => '2026-06-30', 'terms' => [
        ['name' => 'Term I', 'starts_on' => '2026-06-01', 'ends_on' => '2026-06-15'],
        ['name' => 'Term II', 'starts_on' => '2026-06-16', 'ends_on' => '2026-06-30'],
    ]])->assertCreated()->json('data.id');
    $browser->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    $browser->post('/api/v1/structure/classes/presets', ['from' => '9', 'to' => '10'])->assertCreated();
    $classes = collect($browser->get('/api/v1/structure/classes')->json('data'))->pluck('id', 'code');

    return ['year' => $year, 'nine' => $classes['9'], 'ten' => $classes['10']];
}

/** [year, Term I, Term II] working days. */
function workingDays(object $browser, ?string $class = null): array
{
    $meta = $browser->get('/api/v1/calendar'.($class ? "?class={$class}" : ''))->assertOk()->json('meta.working_days');

    return [$meta['year'], ...array_column($meta['terms'], 'days')];
}

it('counts working days from the weekly offs, holidays, working days and closures, for the school and for a class', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = calendarSetup($priya);
    $add = fn (array $entry) => $priya->post("/api/v1/academic-years/{$ids['year']}/calendar", $entry)->assertCreated()->json('data');

    // Every Sunday is off to begin with.
    expect($priya->get('/api/v1/calendar')->json('meta.weekly_offs'))->toEqual(['days' => [7], 'saturdays' => []])
        ->and(workingDays($priya))->toBe([26, 13, 13]);

    // The second and fourth Saturdays off.
    $priya->put("/api/v1/academic-years/{$ids['year']}/weekly-offs", ['days' => [7], 'saturdays' => [4, 2]])->assertOk()->assertJson(['data' => ['days' => [7], 'saturdays' => [2, 4]]]);
    expect(workingDays($priya))->toBe([24, 12, 12]);

    $add(['kind' => 'holiday', 'title' => 'Bakrid', 'starts_on' => '2026-06-15', 'ends_on' => '2026-06-16']);
    expect(workingDays($priya))->toBe([22, 11, 11]);
    // The second Saturday worked in place of it.
    $add(['kind' => 'working_day', 'title' => 'Working Saturday for Bakrid', 'starts_on' => '2026-06-13']);
    expect(workingDays($priya))->toBe([23, 12, 11]);
    $rain = $add(['kind' => 'closure', 'title' => 'Heavy rain', 'starts_on' => '2026-06-17']);
    $add(['kind' => 'event', 'title' => 'Yoga Day', 'starts_on' => '2026-06-21']);
    expect(workingDays($priya))->toBe([22, 12, 10]);

    // Class 10 has a day off for its sports meet and comes on the Sunday after for a model exam.
    $meet = $add(['kind' => 'holiday', 'title' => 'Class 10 sports meet', 'starts_on' => '2026-06-19', 'classes' => [$ids['ten']]]);
    expect($meet['classes'])->toBe([['id' => $ids['ten'], 'name' => 'Class 10']]);
    $add(['kind' => 'working_day', 'title' => 'Model exam', 'starts_on' => '2026-06-28', 'classes' => [$ids['ten'], $ids['nine']]]);
    expect(workingDays($priya))->toBe([22, 12, 10])
        ->and(workingDays($priya, $ids['ten']))->toBe([22, 12, 10])
        ->and(workingDays($priya, $ids['nine']))->toBe([23, 12, 11]);

    // A cancelled closure no longer closes the school, and does not change again.
    $priya->post("/api/v1/calendar/{$rain['id']}/cancel")->assertOk()->assertJsonPath('data.cancelled', true);
    expect(workingDays($priya))->toBe([23, 12, 11]);
    $priya->put("/api/v1/calendar/{$rain['id']}", ['kind' => 'closure', 'title' => 'Flood', 'starts_on' => '2026-06-17'])
        ->assertStatus(422)->assertJsonValidationErrors(['entry' => __('school_setup.calendar.cancelled')]);

    $list = $priya->get('/api/v1/calendar')->json('data');
    expect(array_column($list, 'title'))->toBe(['Working Saturday for Bakrid', 'Bakrid', 'Heavy rain', 'Class 10 sports meet', 'Yoga Day', 'Model exam'])
        ->and($list[5]['classes'])->toBe([['id' => $ids['nine'], 'name' => 'Class 9'], ['id' => $ids['ten'], 'name' => 'Class 10']]);

    // Every Saturday off makes the Saturdays of a month moot; a week needs a working day.
    $priya->put("/api/v1/academic-years/{$ids['year']}/weekly-offs", ['days' => [6, 7], 'saturdays' => [2]])->assertOk()->assertJson(['data' => ['days' => [6, 7], 'saturdays' => []]]);
    $priya->put("/api/v1/academic-years/{$ids['year']}/weekly-offs", ['days' => [1, 2, 3, 4, 5, 6, 7], 'saturdays' => []])
        ->assertStatus(422)->assertJsonValidationErrors(['days' => __('school_setup.calendar.no_working_day')]);

    $events = DB::connection('owner')->table('audit_logs')->where('event', 'like', 'school.%')->where('event', 'like', '%calendar%')->orderBy('id')->get();
    expect($events->pluck('event')->countBy()->all())->toBe(['school.calendar_entry_added' => 6, 'school.calendar_entry_cancelled' => 1])
        ->and($events->first()->subject_label)->toBe('Bakrid, 15/06/2026 – 16/06/2026')
        ->and(json_decode($events[4]->new_values, true)['classes'])->toBe('Class 10');
});

it('keeps entries inside their year, refuses unknown classes, and freezes a closed year\'s calendar', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = calendarSetup($priya);
    $url = "/api/v1/academic-years/{$ids['year']}/calendar";

    $priya->post($url, ['kind' => 'holiday', 'title' => 'Independence Day', 'starts_on' => '2026-08-15'])
        ->assertStatus(422)->assertJsonValidationErrors(['starts_on' => __('school_setup.calendar.outside_year', ['from' => '01/06/2026', 'to' => '30/06/2026'])]);
    $priya->post($url, ['kind' => 'holiday', 'title' => 'Bakrid', 'starts_on' => '2026-06-16', 'ends_on' => '2026-06-15'])
        ->assertStatus(422)->assertJsonValidationErrors(['ends_on' => __('school_setup.calendar.ends_before_start')]);
    $priya->post($url, ['kind' => 'exam', 'title' => 'Unit test', 'starts_on' => '2026-06-16'])->assertStatus(422)->assertJsonValidationErrors('kind');

    $this->giveRoles($this->arun, $this->coimbatore, ['principal']);
    $arun = $this->signIn(self::HOST_COIMBATORE, '9988776655');
    $arun->post('/api/v1/structure/classes/presets', ['from' => '9', 'to' => '9'])->assertCreated();
    $theirs = $arun->get('/api/v1/structure/classes')->json('data.0.id');
    $priya->post($url, ['kind' => 'holiday', 'title' => 'Sports meet', 'starts_on' => '2026-06-19', 'classes' => [$ids['nine'], $theirs]])
        ->assertStatus(422)->assertJsonValidationErrors(['classes' => __('school_setup.calendar.unknown_class')]);

    $entry = $priya->post($url, ['kind' => 'event', 'title' => 'Parents meeting', 'starts_on' => '2026-06-27'])->assertCreated()->json('data.id');
    $priya->put($url = "/api/v1/calendar/{$entry}", ['kind' => 'event', 'title' => 'Parent-teacher meeting', 'starts_on' => '2026-06-27', 'classes' => [$ids['ten']]])->assertOk();
    $log = DB::connection('owner')->table('audit_logs')->where('event', 'school.calendar_entry_updated')->sole();
    expect(json_decode($log->old_values, true))->toBe(['title' => 'Parents meeting', 'classes' => null])
        ->and(json_decode($log->new_values, true))->toBe(['title' => 'Parent-teacher meeting', 'classes' => 'Class 10']);

    // The year's dates cannot leave an entry outside.
    $priya->put("/api/v1/academic-years/{$ids['year']}", ['name' => 'June 2026', 'starts_on' => '2026-06-01', 'ends_on' => '2026-06-20', 'terms' => []])
        ->assertStatus(422)->assertJsonValidationErrors(['starts_on' => __('school_setup.calendar.year_dates_used', ['title' => 'Parent-teacher meeting'])]);

    $next = $priya->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-07-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $priya->post("/api/v1/academic-years/{$next}/activate")->assertOk();
    $priya->post("/api/v1/academic-years/{$next}/make-current")->assertOk();
    $priya->post("/api/v1/academic-years/{$ids['year']}/close")->assertOk();
    $priya->put($url, ['kind' => 'event', 'title' => 'PTM', 'starts_on' => '2026-06-27'])->assertStatus(422)->assertJsonValidationErrors(['year' => __('school_setup.year_closed')]);
    $priya->post("/api/v1/calendar/{$entry}/cancel")->assertStatus(422);
    $priya->put("/api/v1/academic-years/{$ids['year']}/weekly-offs", ['days' => [7], 'saturdays' => [2]])->assertStatus(422);

    $this->inSchool($this->chennai, function () use ($entry) {
        expect(fn () => DB::transaction(fn () => CalendarEntry::query()->where('ulid', $entry)->update(['title' => 'PTM'])))->toThrow(QueryException::class)
            ->and(fn () => DB::transaction(fn () => CalendarEntry::query()->where('ulid', $entry)->delete()))->toThrow(QueryException::class);
    });
});

it('lets the academic coordinator add but not cancel, a class teacher only look, and keeps each school to itself', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = calendarSetup($priya);
    $entry = $priya->post("/api/v1/academic-years/{$ids['year']}/calendar", ['kind' => 'holiday', 'title' => 'Bakrid', 'starts_on' => '2026-06-16'])->json('data.id');

    (function () {
        foreach ([['Meena Rajendran', 'meena@srividya.example', 'class_teacher'], ['Karthik Subramanian', 'karthik@srividya.example', 'academic_coordinator']] as [$name, $email, $role]) {
            $user = $this->makeUser($name, email: $email);
            $this->grant($user, MemberType::Staff, school: $this->chennai);
            $this->giveRoles($user, $this->chennai, [$role]);
        }
        $this->giveRoles($this->arun, $this->coimbatore, ['principal']);
    })->call($this);

    $karthik = $this->signIn(self::HOST_CHENNAI, 'karthik@srividya.example');
    $karthik->post("/api/v1/academic-years/{$ids['year']}/calendar", ['kind' => 'event', 'title' => 'Science exhibition', 'starts_on' => '2026-06-26'])->assertCreated();
    $karthik->post("/api/v1/calendar/{$entry}/cancel")->assertForbidden();

    $meena = $this->signIn(self::HOST_CHENNAI, 'meena@srividya.example');
    $meena->get('/api/v1/calendar')->assertOk()->assertJsonCount(2, 'data');
    $meena->put("/api/v1/calendar/{$entry}", ['kind' => 'holiday', 'title' => 'Eid', 'starts_on' => '2026-06-16'])->assertForbidden();

    $arun = $this->signIn(self::HOST_COIMBATORE, '9988776655');
    $arun->get('/api/v1/calendar')->assertOk()->assertJsonCount(0, 'data');
    $arun->put("/api/v1/calendar/{$entry}", ['kind' => 'holiday', 'title' => 'Eid', 'starts_on' => '2026-06-16'])->assertNotFound();
    $arun->get("/api/v1/calendar?year={$ids['year']}")->assertNotFound();
});
