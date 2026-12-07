<?php

use App\Modules\Students\Models\StudentCorrection;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Browser;
use Tests\TestCase;

/*
| Corrections to name, date of birth and category through the Principal's approval, and bulk
| update (decision 98, part E2).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
});

/**
 * Chennai's 2026-27 with Class 6 A, Tagore house and two students. Returns their public IDs and the year's.
 *
 * @return array<string, string>
 */
function correctionSetup(Browser $browser): array
{
    $browser->post('/api/v1/structure/classes/presets', ['from' => '6', 'to' => '6'])->assertCreated();
    $six = $browser->get('/api/v1/structure/classes')->json('data.0.id');
    $year = $browser->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $browser->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $six, 'names' => ['A'], 'medium' => 'en'])->assertCreated();
    $section = $browser->get('/api/v1/students/choices')->json('data.years.0.sections.0.id');
    $house = $browser->post('/api/v1/structure/houses', ['name' => 'Tagore', 'colour' => '#1d4ed8'])->assertCreated()->json('data.id');
    $admit = fn (string $name, array $more = []) => $browser->post('/api/v1/students', ['section' => $section, 'admission_date' => '2026-06-01', 'date_of_birth' => '2015-03-14', 'gender' => 'female', 'full_name' => $name, ...$more])->assertCreated()->json('data.id');

    return ['kavya' => $admit('Kavya M'), 'nila' => $admit('Nila Ramesh'), 'year' => $year, 'section' => $section, 'house' => $house];
}

function principalAtChennai(TestCase $t): Browser
{
    return (function () {
        $principal = $this->makeUser('Meenakshi Sundaram', '9840044444');
        $this->grant($principal, MemberType::Staff, school: $this->chennai);
        $this->giveRoles($principal, $this->chennai, ['principal']);

        return $this->signIn(self::HOST_CHENNAI, '9840044444');
    })->call($t);
}

it('sends a change of name, date of birth or category to the principal, saves the rest, and applies it when approved', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = correctionSetup($priya);
    $profile = $priya->get("/api/v1/students/{$ids['kavya']}")->json('data');
    $edit = fn (array $changes) => $priya->put("/api/v1/students/{$ids['kavya']}", [...$profile, 'section' => null, ...$changes]);

    // Without a reason nothing is saved, not even the blood group.
    $edit(['full_name' => 'Kavya Murugan', 'category' => 'obc', 'date_of_birth' => '2015-03-04', 'blood_group' => 'B+'])
        ->assertStatus(422)->assertJsonValidationErrors('correction_reason');
    expect($priya->get("/api/v1/students/{$ids['kavya']}")->json('data.blood_group'))->toBeNull();

    $saved = $edit(['full_name' => 'Kavya Murugan', 'category' => 'obc', 'date_of_birth' => '2015-03-04', 'blood_group' => 'B+', 'correction_reason' => 'As in the birth certificate'])->assertOk();
    expect($saved->json('data'))->toMatchArray(['full_name' => 'Kavya M', 'category' => null, 'date_of_birth' => '2015-03-14', 'blood_group' => 'B+'])
        ->and($saved->json('data.correction.changes'))->toBe([
            'full_name' => ['from' => 'Kavya M', 'to' => 'Kavya Murugan'],
            'date_of_birth' => ['from' => '2015-03-14', 'to' => '2015-03-04'],
            'category' => ['from' => null, 'to' => 'obc'],
        ])
        ->and($saved->json('data.correction.requested_by'))->toBe('Priya Raghavan');

    // One waits at a time; other changes still save.
    $edit(['full_name' => 'K. Murugan', 'correction_reason' => 'Initial first'])->assertStatus(422)->assertJsonValidationErrors('correction_reason');
    $edit(['blood_group' => 'O+'])->assertOk()->assertJsonPath('data.blood_group', 'O+');

    // It waits for the principal, who reads what changes.
    $principal = principalAtChennai($this);
    $waiting = $principal->get('/api/v1/approvals?box=waiting')->assertOk()->json('data');
    expect($waiting)->toHaveCount(1)->and($waiting[0]['title'])->toBe('Correct the details of Kavya M (0001)');
    $principal->get("/api/v1/approvals/{$waiting[0]['id']}")->assertOk()->assertJsonPath('data.payload', [
        'student' => 'Kavya M (0001)', 'full_name' => 'Kavya M → Kavya Murugan', 'date_of_birth' => '14/03/2015 → 04/03/2015', 'category' => 'none → OBC', 'reason' => 'As in the birth certificate',
    ]);
    // The school admin who asked cannot decide it.
    $priya->post("/api/v1/approvals/{$waiting[0]['id']}/approve")->assertStatus(422);

    $principal->post("/api/v1/approvals/{$waiting[0]['id']}/approve")->assertOk();
    $now = $priya->get("/api/v1/students/{$ids['kavya']}")->json('data');
    expect($now)->toMatchArray(['full_name' => 'Kavya Murugan', 'category' => 'obc', 'date_of_birth' => '2015-03-04', 'blood_group' => 'O+', 'correction' => null]);
    $log = DB::connection('owner')->table('audit_logs')->where('event', 'student.updated')->orderByDesc('id')->first();
    expect(json_decode($log->new_values, true))->toMatchArray(['full_name' => 'Kavya Murugan'])
        ->and($log->user_id)->not->toBe($this->priya->id);
    expect(DB::connection('owner')->table('student_corrections')->sole()->status)->toBe('approved');

    $this->inSchool($this->chennai, function () {
        expect(fn () => DB::transaction(fn () => StudentCorrection::query()->delete()))->toThrow(QueryException::class);
    });
});

it('leaves the student as they were when the principal rejects or the school admin withdraws', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = correctionSetup($priya);
    $profile = $priya->get("/api/v1/students/{$ids['nila']}")->json('data');
    $ask = fn (string $name) => $priya->put("/api/v1/students/{$ids['nila']}", [...$profile, 'full_name' => $name, 'correction_reason' => 'Spelling'])->assertOk();
    $principal = principalAtChennai($this);

    $ask('Nila R');
    $id = $principal->get('/api/v1/approvals?box=waiting')->json('data.0.id');
    $principal->post("/api/v1/approvals/{$id}/reject", ['comment' => 'The TC says Nila Ramesh'])->assertOk();
    expect($priya->get("/api/v1/students/{$ids['nila']}")->json('data'))->toMatchArray(['full_name' => 'Nila Ramesh', 'correction' => null]);

    $ask('Nila Rameshkumar');
    $mine = $priya->get('/api/v1/approvals?box=mine')->json('data.0.id');
    $priya->post("/api/v1/approvals/{$mine}/cancel")->assertOk();
    expect(DB::connection('owner')->table('student_corrections')->orderBy('id')->pluck('status')->all())->toBe(['rejected', 'cancelled'])
        ->and($priya->get("/api/v1/students/{$ids['nila']}")->json('data.full_name'))->toBe('Nila Ramesh');
});

it('changes one field for several students at once, each audited, and never name, date of birth or category', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = correctionSetup($priya);
    $priya->post('/api/v1/custom-fields/student', ['key' => 'school_bus', 'label' => 'Comes by school bus', 'type' => 'yes_no'])->assertCreated();
    $both = [$ids['kavya'], $ids['nila']];
    $bulk = fn (string $field, mixed $value, ?array $students = null) => $priya->post('/api/v1/students/bulk-update', ['year' => $ids['year'], 'students' => $students ?? $both, 'field' => $field, 'value' => $value]);

    $bulk('religion', 'christian')->assertOk()->assertJsonPath('data', ['changed' => 2, 'chosen' => 2]);
    $bulk('religion', 'christian')->assertOk()->assertJsonPath('data.changed', 0);
    $bulk('is_rte', true)->assertOk();
    $bulk('custom:school_bus', true)->assertOk();
    $bulk('house', $ids['house'], [$ids['kavya']])->assertOk()->assertJsonPath('data.changed', 1);

    $kavya = $priya->get("/api/v1/students/{$ids['kavya']}")->json('data');
    expect($kavya)->toMatchArray(['religion' => 'christian', 'is_rte' => true])->and($kavya['custom_fields']['school_bus'])->toBeTrue();
    $enrollment = $priya->get("/api/v1/students/enrollments/{$kavya['enrollments'][0]['id']}")->json('data');
    expect($enrollment['house']['name'] ?? $enrollment['house'])->toBeIn(['Tagore', ['name' => 'Tagore']]);
    expect(DB::connection('owner')->table('audit_logs')->where('event', 'student.updated')->count())->toBe(6);

    $bulk('full_name', 'X')->assertStatus(422)->assertJsonValidationErrors('field');
    $bulk('category', 'sc')->assertStatus(422)->assertJsonValidationErrors('field');
    $bulk('religion', 'pagan')->assertStatus(422)->assertJsonValidationErrors('value');
    $bulk('nationality', '')->assertStatus(422)->assertJsonValidationErrors('value');
    $bulk('religion', 'hindu', [$ids['kavya'], '01JZZZZZZZZZZZZZZZZZZZZZZZ'])->assertStatus(422)->assertJsonValidationErrors('students');
    $bulk('religion', 'hindu', array_fill(0, 101, $ids['kavya']))->assertStatus(422);

    $nurse = $this->makeUser('Sister Mary Joseph', '9840066666');
    $this->grant($nurse, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($nurse, $this->chennai, ['nurse']);
    $this->signIn(self::HOST_CHENNAI, '9840066666')->post('/api/v1/students/bulk-update', ['year' => $ids['year'], 'students' => $both, 'field' => 'religion', 'value' => 'hindu'])->assertForbidden();
});
