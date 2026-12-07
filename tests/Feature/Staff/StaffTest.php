<?php

use App\Modules\Staff\Models\Staff;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Browser;

/*
| Staff records, departments and designations (decision 100, Phase 2 M3 part A).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
});

/** @return array<string, mixed> */
function lakshmi(array $overrides = []): array
{
    return [
        'full_name' => 'S. Lakshmi', 'name_local' => 'சு. லட்சுமி', 'gender' => 'female', 'date_of_birth' => '1985-07-21',
        'mobile' => '98400 22334', 'email' => 'Lakshmi.S@srividya.example', 'staff_type' => 'teaching', 'classification' => 'tgt',
        'joined_on' => '2014-06-02', 'address' => ['line' => '4, Bharathi Street, Mylapore', 'city' => 'Chennai', 'state' => '33', 'pin_code' => '600004'],
        ...$overrides,
    ];
}

/** Adds the usual departments and designations; returns name => public ID for each. */
function staffLists(Browser $browser): array
{
    $browser->post('/api/v1/staff-lists/departments/usual', ['keys' => ['Mathematics', 'Science', 'Administration']])->assertCreated()->assertJsonPath('meta.added', 3);
    $browser->post('/api/v1/staff-lists/designations/usual', ['keys' => ['Principal', 'TGT', 'Driver']])->assertCreated();
    $ids = [];
    foreach (['departments', 'designations'] as $list) {
        foreach ($browser->get("/api/v1/staff-lists/{$list}")->json('data') as $item) {
            $ids[$item['name']] = $item['id'];
        }
    }

    return $ids;
}

it('adds a member of staff with the next employee number, and changes their details, audited', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = staffLists($priya);

    $added = $priya->post('/api/v1/staff', lakshmi(['department' => $ids['Mathematics'], 'designation' => $ids['TGT']]))->assertCreated()->json('data');
    expect($added)->toMatchArray([
        'employee_code' => '001', 'full_name' => 'S. Lakshmi', 'mobile' => '+919840022334', 'email' => 'lakshmi.s@srividya.example',
        'classification' => 'tgt', 'status' => 'active', 'department' => ['id' => $ids['Mathematics'], 'name' => 'Mathematics'],
    ]);

    // A driver: not teaching, so no classification; reports to the teacher for this test.
    $driver = $priya->post('/api/v1/staff', lakshmi(['full_name' => 'M. Raja', 'gender' => 'male', 'staff_type' => 'non_teaching', 'classification' => 'pgt', 'mobile' => null, 'email' => null,
        'designation' => $ids['Driver'], 'reports_to' => $added['id'], 'employee_code' => 'DRV-01']))->assertCreated()->json('data');
    expect($driver)->toMatchArray(['employee_code' => 'DRV-01', 'classification' => null, 'reports_to' => ['id' => $added['id'], 'name' => 'S. Lakshmi']]);
    expect($priya->get("/api/v1/staff/{$added['id']}")->json('data.reports'))->toBe([['id' => $driver['id'], 'name' => 'M. Raja']]);

    // Nobody reports to someone who reports to them; numbers are unique ignoring case.
    $priya->put("/api/v1/staff/{$added['id']}", lakshmi(['reports_to' => $driver['id']]))->assertStatus(422)->assertJsonValidationErrors('reports_to');
    $priya->post('/api/v1/staff', lakshmi(['employee_code' => 'drv-01']))->assertStatus(422)->assertJsonValidationErrors('employee_code');
    $priya->post('/api/v1/staff', lakshmi(['date_of_birth' => '2020-01-01']))->assertStatus(422)->assertJsonValidationErrors('date_of_birth');
    $priya->post('/api/v1/staff', lakshmi(['mobile' => '12345']))->assertStatus(422)->assertJsonValidationErrors('mobile');

    $priya->put("/api/v1/staff/{$added['id']}", lakshmi(['classification' => 'pgt', 'department' => $ids['Science'], 'designation' => $ids['TGT']]))->assertOk()
        ->assertJsonPath('data.classification', 'pgt')->assertJsonPath('data.department.name', 'Science');
    $log = DB::connection('owner')->table('audit_logs')->where('event', 'staff.updated')->sole();
    expect(array_keys(json_decode($log->new_values, true)))->toEqualCanonicalizing(['classification', 'department_id']);

    // An archived department stays with those who have it, and is not offered to anyone new.
    $priya->post("/api/v1/staff-lists/departments/{$ids['Science']}/archive")->assertOk()->assertJsonPath('data.archived', true);
    $priya->put("/api/v1/staff/{$added['id']}", lakshmi(['classification' => 'pgt', 'department' => $ids['Science'], 'designation' => $ids['TGT'], 'confirmed_on' => '2015-06-01']))->assertOk();
    $priya->post('/api/v1/staff', lakshmi(['department' => $ids['Science']]))->assertStatus(422)->assertJsonValidationErrors('department');
});

it('relieves a member of staff for a reason, keeps the record, and lists them apart', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $id = $priya->post('/api/v1/staff', lakshmi())->assertCreated()->json('data.id');

    $priya->post("/api/v1/staff/{$id}/relieve", ['relieved_on' => '2010-01-01', 'reason' => 'Moved'])->assertStatus(422)->assertJsonValidationErrors('relieved_on');
    $priya->post("/api/v1/staff/{$id}/relieve", ['relieved_on' => '2026-11-30', 'reason' => 'Moved to Coimbatore'])->assertOk()
        ->assertJsonPath('data.status', 'relieved')->assertJsonPath('data.relieving_reason', 'Moved to Coimbatore');
    $priya->put("/api/v1/staff/{$id}", lakshmi(['full_name' => 'S. Lakshmi Devi']))->assertStatus(422);

    expect($priya->get('/api/v1/staff')->json('meta.total'))->toBe(0)
        ->and($priya->get('/api/v1/staff?status=relieved')->json('data.0.name'))->toBe('S. Lakshmi');

    $this->inSchool($this->chennai, function () {
        expect(fn () => DB::transaction(fn () => Staff::query()->delete()))->toThrow(QueryException::class);
    });
});

it('gives the directory names, designations and numbers only, and finds staff in the search box', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = staffLists($priya);
    $id = $priya->post('/api/v1/staff', lakshmi(['designation' => $ids['TGT'], 'department' => $ids['Mathematics']]))->assertCreated()->json('data.id');

    $receptionist = $this->makeUser('Kavitha Rao', '9840077777');
    $this->grant($receptionist, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($receptionist, $this->chennai, ['receptionist']);
    $kavitha = $this->signIn(self::HOST_CHENNAI, '9840077777');

    $row = $kavitha->get('/api/v1/staff?search=lakshmi')->assertOk()->json('data.0');
    expect(array_keys($row))->toEqualCanonicalizing(['id', 'name', 'name_local', 'designation', 'department', 'mobile', 'staff_type', 'photo']);
    expect($kavitha->get("/api/v1/staff/{$id}")->assertOk()->json('data'))->not->toHaveKeys(['date_of_birth', 'address', 'employee_code']);
    $kavitha->get('/api/v1/staff?status=relieved')->assertStatus(422);
    $kavitha->post('/api/v1/staff', lakshmi())->assertForbidden();
    $kavitha->get('/api/v1/staff-lists/departments')->assertForbidden();

    // The receptionist also finds students and guardians (decision 97).
    expect($kavitha->get('/api/v1/me')->json('data.search'))->toBe(['students', 'guardians', 'staff'])
        ->and($priya->get('/api/v1/search?q=22334')->json('data'))->toBe([['source' => 'staff', 'hits' => [[
            'id' => $id, 'title' => 'S. Lakshmi', 'subtitle' => 'TGT · Mathematics', 'route' => ['name' => 'staff-member', 'params' => ['id' => $id]],
        ]]]]);

    // A class teacher has neither until staff logins and allocation (parts C and D).
    $teacher = $this->makeUser('Divya Krishnan', '9840011111');
    $this->grant($teacher, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($teacher, $this->chennai, ['class_teacher']);
    $this->signIn(self::HOST_CHENNAI, '9840011111')->get('/api/v1/staff')->assertForbidden();
});
