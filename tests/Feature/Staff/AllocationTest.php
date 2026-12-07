<?php

use App\Modules\Staff\Models\TeachingAllocation;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Browser;

/*
| Class teachers and subjects (decision 102, Phase 2 M3 part C).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
});

/**
 * Class 6 A and B in 2026-27 (and 6 A in 2027-28) with English and Mathematics (5 and 6 periods
 * a week), a Hindi batch, two teachers and a driver. Returns their public IDs.
 *
 * @return array<string, string>
 */
function allocationSetup(Browser $browser): array
{
    $browser->post('/api/v1/structure/classes/presets', ['from' => '6', 'to' => '6'])->assertCreated();
    $six = $browser->get('/api/v1/structure/classes')->json('data.0.id');
    $year = $browser->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $next = $browser->post('/api/v1/academic-years', ['name' => '2027-28', 'starts_on' => '2027-06-01', 'ends_on' => '2028-04-30'])->json('data.id');
    $browser->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $six, 'names' => ['A', 'B'], 'medium' => 'en'])->assertCreated();
    $browser->post("/api/v1/academic-years/{$next}/sections", ['school_class_id' => $six, 'names' => ['A'], 'medium' => 'en'])->assertCreated();
    $subject = fn (string $name, string $kind) => $browser->post('/api/v1/structure/subjects', ['name' => $name, 'kind' => $kind])->assertCreated()->json('data.id');
    $ids = ['year' => $year, 'next' => $next, 'english' => $subject('English', 'language'), 'maths' => $subject('Mathematics', 'scholastic'), 'hindi' => $subject('Hindi', 'language'), 'science' => $subject('Science', 'scholastic')];
    foreach ([$year, $next] as $y) {
        $browser->put("/api/v1/academic-years/{$y}/class-subjects", ['school_class_id' => $six, 'subjects' => [
            ['subject_id' => $ids['english'], 'periods_per_week' => 5], ['subject_id' => $ids['maths'], 'periods_per_week' => 6],
        ]])->assertOk();
    }
    $ids['batch'] = $browser->post("/api/v1/academic-years/{$year}/batches", ['name' => 'Class 6-8 Hindi', 'kind' => 'language', 'subject_id' => $ids['hindi']])->assertCreated()->json('data.id');
    $staff = fn (string $name, string $type) => $browser->post('/api/v1/staff', ['full_name' => $name, 'gender' => 'female', 'staff_type' => $type, 'joined_on' => '2015-06-01'])->assertCreated()->json('data.id');
    $ids['lakshmi'] = $staff('S. Lakshmi', 'teaching');
    $ids['revathi'] = $staff('K. Revathi', 'teaching');
    $ids['raja'] = $staff('M. Raja', 'non_teaching');
    $sections = collect($browser->get('/api/v1/teaching')->json('data.sections'))->pluck('id', 'label')->all();

    return [...$ids, '6A' => $sections['Class 6 A'], '6B' => $sections['Class 6 B']];
}

it('gives a section its class teacher and subject teachers, keeps who taught before, and shows each teacher\'s load', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = allocationSetup($priya);

    $data = $priya->put("/api/v1/teaching/sections/{$ids['6A']}", ['class_teacher' => $ids['lakshmi'], 'subjects' => [$ids['english'] => $ids['lakshmi'], $ids['maths'] => $ids['revathi']]])->assertOk()->json('data');
    $sixA = collect($data['sections'])->firstWhere('label', 'Class 6 A');
    expect($sixA['class_teacher']['name'])->toBe('S. Lakshmi')
        ->and(collect($sixA['subjects'])->pluck('teacher.name', 'name')->all())->toBe(['English' => 'S. Lakshmi', 'Mathematics' => 'K. Revathi']);
    $priya->put("/api/v1/teaching/sections/{$ids['6B']}", ['subjects' => [$ids['english'] => $ids['lakshmi']]])->assertOk();
    $priya->put("/api/v1/teaching/batches/{$ids['batch']}", ['teacher' => $ids['revathi']])->assertOk();

    // Only working teaching staff; only the class's subjects.
    $priya->put("/api/v1/teaching/sections/{$ids['6A']}", ['class_teacher' => $ids['raja']])->assertStatus(422)->assertJsonValidationErrors('teacher');
    $priya->put("/api/v1/teaching/sections/{$ids['6A']}", ['subjects' => [$ids['science'] => $ids['lakshmi']]])->assertStatus(422)->assertJsonValidationErrors('subjects');

    $load = collect($priya->get('/api/v1/teaching/workload')->assertOk()->json('data'))->keyBy('staff.name');
    expect($load['S. Lakshmi'])->toMatchArray(['class_teacher_of' => ['Class 6 A'], 'periods' => 10, 'periods_unknown' => false])
        ->and(array_column($load['S. Lakshmi']['subjects'], 'section'))->toBe(['Class 6 A', 'Class 6 B'])
        ->and($load['K. Revathi'])->toMatchArray(['batches' => ['Class 6-8 Hindi'], 'periods' => 6])
        ->and($load->keys()->all())->not->toContain('M. Raja');

    // A new class teacher: the old row ends, the history stays.
    $priya->put("/api/v1/teaching/sections/{$ids['6A']}", ['class_teacher' => $ids['revathi']])->assertOk();
    $rows = DB::connection('owner')->table('teaching_allocations')->where('kind', 'class_teacher')->orderBy('id')->get();
    expect($rows)->toHaveCount(2)->and($rows[0]->ended_at)->not->toBeNull()->and($rows[1]->ended_at)->toBeNull();
    expect(DB::connection('owner')->table('audit_logs')->where('event', 'teaching_allocation.created')->count())->toBe(6);

    // Relieving a teacher ends what she was given.
    $priya->post("/api/v1/staff/{$ids['lakshmi']}/relieve", ['relieved_on' => '2026-11-30', 'reason' => 'Moved to Coimbatore'])->assertOk();
    $sixA = collect($priya->get('/api/v1/teaching')->json('data.sections'))->firstWhere('label', 'Class 6 A');
    expect(collect($sixA['subjects'])->pluck('teacher', 'name')->all())->toBe(['English' => null, 'Mathematics' => ['id' => $ids['revathi'], 'name' => 'K. Revathi']]);

    $this->inSchool($this->chennai, function () {
        expect(fn () => DB::transaction(fn () => TeachingAllocation::query()->delete()))->toThrow(QueryException::class)
            ->and(fn () => DB::transaction(fn () => TeachingAllocation::query()->whereNotNull('ended_at')->update(['staff_id' => 1])))->toThrow(QueryException::class);
    });
});

it('copies a year\'s teachers into the next where nobody is given, and never changes a closed year', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = allocationSetup($priya);
    $priya->put("/api/v1/teaching/sections/{$ids['6A']}", ['class_teacher' => $ids['lakshmi'], 'subjects' => [$ids['english'] => $ids['lakshmi'], $ids['maths'] => $ids['revathi']]])->assertOk();

    $copied = $priya->post('/api/v1/teaching/copy', ['from' => $ids['year'], 'to' => $ids['next']])->assertOk();
    expect($copied->json('meta.given'))->toBe(3)
        ->and($copied->json('data.year.name'))->toBe('2027-28')
        ->and($copied->json('data.sections.0.class_teacher.name'))->toBe('S. Lakshmi');
    expect($priya->post('/api/v1/teaching/copy', ['from' => $ids['year'], 'to' => $ids['next']])->json('meta.given'))->toBe(0);

    // A year moves planned, active, closed.
    DB::connection('owner')->table('academic_years')->where('ulid', $ids['next'])->update(['status' => 'active']);
    DB::connection('owner')->table('academic_years')->where('ulid', $ids['next'])->update(['status' => 'closed']);
    $next = $priya->get("/api/v1/teaching?year={$ids['next']}")->json('data.sections.0.id');
    $priya->put("/api/v1/teaching/sections/{$next}", ['class_teacher' => $ids['revathi']])->assertStatus(422)->assertJsonValidationErrors('year');
});

it('lets the principal, vice principal and school admin choose teachers; others with the staff record only see them', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = allocationSetup($priya);

    $accountant = $this->makeUser('Karthik Subramanian', '9840012345');
    $this->grant($accountant, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($accountant, $this->chennai, ['accountant']);
    $karthik = $this->signIn(self::HOST_CHENNAI, '9840012345');
    $karthik->get('/api/v1/teaching')->assertOk();
    $karthik->put("/api/v1/teaching/sections/{$ids['6A']}", ['class_teacher' => $ids['lakshmi']])->assertForbidden();

    $vice = $this->makeUser('Lalitha Venkat', '9840033333');
    $this->grant($vice, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($vice, $this->chennai, ['vice_principal']);
    $this->signIn(self::HOST_CHENNAI, '9840033333')->put("/api/v1/teaching/sections/{$ids['6A']}", ['class_teacher' => $ids['lakshmi']])->assertOk();
});
