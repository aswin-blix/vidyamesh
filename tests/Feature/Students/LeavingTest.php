<?php

use App\Modules\Students\Models\StudentStatusChange;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Browser;

/*
| Withdrawal, strike-off and re-admission (decision 106, Phase 2 M5 part A).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $this->travelTo(now()->setDate(2026, 12, 7));
});

/** Chennai's 2026-27, current, with Class 6 A and B, and Kavya and Nila in 6 A. Returns their IDs. */
function leavingSetup(Browser $browser): array
{
    $browser->post('/api/v1/structure/classes/presets', ['from' => '6', 'to' => '6'])->assertCreated();
    $six = $browser->get('/api/v1/structure/classes')->json('data.0.id');
    $year = $browser->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $browser->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $six, 'names' => ['A', 'B'], 'medium' => 'en'])->assertCreated();
    $sections = collect($browser->get('/api/v1/students/choices')->json('data.years.0.sections'))->pluck('id', 'label');
    $admit = fn (string $name) => $browser->post('/api/v1/students', ['section' => $sections['Class 6 A'], 'admission_date' => '2026-06-01', 'full_name' => $name, 'date_of_birth' => '2015-03-14', 'gender' => 'female'])->assertCreated()->json('data.id');

    return ['kavya' => $admit('Kavya M'), 'nila' => $admit('Nila R'), '6A' => $sections['Class 6 A'], '6B' => $sections['Class 6 B']];
}

it('withdraws a student on a date for a reason: her enrollment closes, she leaves the class lists, and the history keeps it', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = leavingSetup($priya);

    $priya->post("/api/v1/students/{$ids['kavya']}/leave", ['status' => 'withdrawn', 'effective_on' => '2026-05-01', 'reason' => 'Moving'])->assertStatus(422)->assertJsonValidationErrors('effective_on');
    $priya->post("/api/v1/students/{$ids['kavya']}/leave", ['status' => 'withdrawn', 'effective_on' => '2026-12-31', 'reason' => 'Moving'])->assertStatus(422)->assertJsonValidationErrors('effective_on');
    $page = $priya->post("/api/v1/students/{$ids['kavya']}/leave", ['status' => 'withdrawn', 'effective_on' => '2026-11-30', 'reason' => 'Family moved to Bengaluru'])->assertOk()->json('data');
    expect($page['status'])->toBe('withdrawn')
        ->and($page['enrollments'][0])->toMatchArray(['status' => 'withdrawn', 'left_on' => '2026-11-30'])
        ->and($page['status_history'])->toBe([['from' => 'active', 'to' => 'withdrawn', 'on' => '2026-11-30', 'reason' => 'Family moved to Bengaluru', 'by' => 'Priya Raghavan']]);

    // Out of the year's list and the section, but found among those who left.
    expect(collect($priya->get('/api/v1/students')->json('data'))->pluck('name')->all())->toBe(['Nila R'])
        ->and(collect($priya->get('/api/v1/students?only=left')->json('data'))->pluck('name')->all())->toBe(['Kavya M'])
        ->and(collect($priya->get("/api/v1/students/sections/{$ids['6A']}")->json('data.students'))->pluck('student.name')->all())->toBe(['Nila R']);

    $priya->post("/api/v1/students/{$ids['kavya']}/leave", ['status' => 'struck_off', 'effective_on' => '2026-12-01', 'reason' => 'Again'])->assertStatus(422)->assertJsonValidationErrors('status');
    $priya->post("/api/v1/students/{$ids['nila']}/leave", ['status' => 'struck_off', 'effective_on' => '2026-12-01', 'reason' => 'Absent for 45 days without word'])->assertOk()->assertJsonPath('data.status', 'struck_off');

    $this->inSchool($this->chennai, function () {
        expect(fn () => DB::transaction(fn () => StudentStatusChange::query()->delete()))->toThrow(QueryException::class)
            ->and(fn () => DB::transaction(fn () => StudentStatusChange::query()->update(['reason' => 'x'])))->toThrow(QueryException::class);
    });
});

it('re-admits a student into the same year\'s enrollment, keeping her admission number', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = leavingSetup($priya);
    $before = $priya->get("/api/v1/students/{$ids['kavya']}")->json('data.admission_no');
    $priya->post("/api/v1/students/{$ids['kavya']}/leave", ['status' => 'withdrawn', 'effective_on' => '2026-09-30', 'reason' => 'Moving'])->assertOk();

    $priya->post("/api/v1/students/{$ids['nila']}/readmit", ['section' => $ids['6B'], 'effective_on' => '2026-12-01', 'reason' => 'x'])->assertStatus(422)->assertJsonValidationErrors('status');
    $priya->post("/api/v1/students/{$ids['kavya']}/readmit", ['section' => $ids['6B'], 'effective_on' => '2026-09-01', 'reason' => 'Back'])->assertStatus(422)->assertJsonValidationErrors('effective_on');
    $page = $priya->post("/api/v1/students/{$ids['kavya']}/readmit", ['section' => $ids['6B'], 'effective_on' => '2026-12-01', 'reason' => 'The family came back'])->assertOk()->json('data');

    expect($page)->toMatchArray(['status' => 'active', 'admission_no' => $before])
        ->and($page['enrollments'])->toHaveCount(1)
        ->and($page['enrollments'][0])->toMatchArray(['status' => 'enrolled', 'left_on' => null, 'section' => ['id' => $ids['6B'], 'label' => 'Class 6 B']])
        ->and(array_column($page['status_history'], 'to'))->toBe(['active', 'withdrawn']);
    expect(collect($priya->get('/api/v1/students')->json('data'))->pluck('name')->sort()->values()->all())->toBe(['Kavya M', 'Nila R']);
});

it('lets the principal and school admin withdraw and re-admit; the vice principal only sees it', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = leavingSetup($priya);
    $vice = $this->makeUser('Lalitha Venkat', '9840033333');
    $this->grant($vice, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($vice, $this->chennai, ['vice_principal']);
    $this->signIn(self::HOST_CHENNAI, '9840033333')->post("/api/v1/students/{$ids['kavya']}/leave", ['status' => 'withdrawn', 'effective_on' => '2026-11-30', 'reason' => 'x'])->assertForbidden();
});
