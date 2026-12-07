<?php

use App\Platform\Identity\Enums\MemberType;
use Illuminate\Support\Facades\DB;
use Tests\Support\Browser;

/*
| The Students list's filters and export, and the basic view (decision 97, part E1).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
});

/**
 * Chennai's 2026-27 with Class 6 A and three students: Kavya (girl, OBC, RTE, Aadhaar, PEN, in
 * Tagore house), Arjun (boy, admitted in 2022, with a disability and no Aadhaar) and Nila (girl,
 * SC). Returns their public IDs and the year's.
 *
 * @return array<string, string>
 */
function listSetup(Browser $browser): array
{
    $browser->post('/api/v1/structure/classes/presets', ['from' => '6', 'to' => '6'])->assertCreated();
    $six = $browser->get('/api/v1/structure/classes')->json('data.0.id');
    $year = $browser->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $browser->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $six, 'names' => ['A'], 'medium' => 'en'])->assertCreated();
    $section = $browser->get('/api/v1/students/choices')->json('data.years.0.sections.0.id');
    $house = $browser->post('/api/v1/structure/houses', ['name' => 'Tagore', 'colour' => '#1d4ed8'])->assertCreated()->json('data.id');
    $admit = fn (array $student) => $browser->post('/api/v1/students', ['section' => $section, 'admission_date' => '2026-06-01', 'date_of_birth' => '2015-03-14', ...$student])->assertCreated()->json('data.id');

    $kavya = $admit(['full_name' => 'Kavya Murugan', 'gender' => 'female', 'category' => 'obc', 'is_rte' => true, 'aadhaar_last4' => '4821', 'pen' => '12345678901', 'apaar_id' => '987654321098', 'blood_group' => 'B+']);
    $arjun = $admit(['full_name' => 'Arjun Selvam', 'gender' => 'male', 'admission_date' => '2022-06-01', 'date_of_birth' => '2014-11-02', 'cwsn_type' => 'low_vision', 'state_student_id' => 'TN2201234567']);
    $nila = $admit(['full_name' => 'Nila Ramesh', 'gender' => 'female', 'category' => 'sc', 'aadhaar_last4' => '1122']);

    $enrollment = $browser->get("/api/v1/students/{$kavya}")->json('data.enrollments.0.id');
    $browser->put("/api/v1/students/enrollments/{$enrollment}", ['house' => $house, 'reason' => 'Houses given'])->assertOk();

    return compact('kavya', 'arjun', 'nila', 'house', 'year', 'section');
}

it('filters the year\'s students by the details of their profile', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = listSetup($priya);
    $names = fn (array $query) => collect($priya->get('/api/v1/students?'.http_build_query($query))->assertOk()->json('data'))->pluck('name')->sort()->values()->all();

    expect($names([]))->toBe(['Arjun Selvam', 'Kavya Murugan', 'Nila Ramesh'])
        ->and($names(['gender' => 'female']))->toBe(['Kavya Murugan', 'Nila Ramesh'])
        ->and($names(['category' => 'sc']))->toBe(['Nila Ramesh'])
        ->and($names(['house' => $ids['house']]))->toBe(['Kavya Murugan'])
        ->and($names(['only' => 'rte']))->toBe(['Kavya Murugan'])
        ->and($names(['only' => 'cwsn']))->toBe(['Arjun Selvam'])
        ->and($names(['only' => 'new']))->toBe(['Kavya Murugan', 'Nila Ramesh'])
        ->and($names(['missing' => 'aadhaar']))->toBe(['Arjun Selvam'])
        ->and($names(['missing' => 'pen']))->toBe(['Arjun Selvam', 'Nila Ramesh'])
        ->and($names(['missing' => 'blood_group', 'gender' => 'female']))->toBe(['Nila Ramesh'])
        // The national and state IDs, typed whole, as they are printed.
        ->and($names(['search' => '9876 5432 1098']))->toBe(['Kavya Murugan'])
        ->and($names(['search' => '12345678901']))->toBe(['Kavya Murugan'])
        ->and($names(['search' => 'tn2201234567']))->toBe(['Arjun Selvam']);

    $priya->get('/api/v1/students?missing=marks')->assertStatus(422)->assertJsonValidationErrors('missing');
    $priya->get('/api/v1/students?house=tagore')->assertStatus(422)->assertJsonValidationErrors('house');
});

it('exports the list as filtered, with Aadhaar masked, and logs it; only for those who may export personal data', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = listSetup($priya);
    $priya->post('/api/v1/custom-fields/student', ['key' => 'school_bus', 'label' => 'Comes by school bus', 'type' => 'yes_no'])->assertCreated();

    $response = $priya->get('/api/v1/students/export?format=csv&gender=female')->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertHeader('Content-Disposition', 'attachment; filename="students-2026-27-'.now('Asia/Kolkata')->format('Y-m-d').'.csv"');
    $lines = array_map(str_getcsv(...), array_values(array_filter(explode("\n", ltrim($response->getContent(), "\u{FEFF}")))));
    $headings = $lines[0];
    expect($lines)->toHaveCount(3)
        ->and($headings)->toContain('Admission number', 'Aadhaar', 'Disability', 'Comes by school bus')
        ->and(array_combine($headings, $lines[1]))->toMatchArray(['Name' => 'Kavya Murugan', 'Class and section' => 'Class 6 A', 'House' => 'Tagore', 'Category' => 'OBC', 'Aadhaar' => 'XXXX-XXXX-4821', 'RTE' => 'Yes', 'Date of birth' => '14/03/2015'])
        ->and(array_combine($headings, $lines[2])['Name'])->toBe('Nila Ramesh');

    $priya->get('/api/v1/students/export')->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $log = DB::connection('owner')->table('audit_logs')->where('event', 'data.exported')->orderBy('id')->first();
    expect(json_decode($log->new_values, true))->toMatchArray(['list' => 'Students 2026-27', 'rows' => 2, 'personal' => 'yes'])
        ->and(json_decode(json_decode($log->new_values, true)['filter'], true))->toBe(['year' => '2026-27', 'gender' => 'female']);

    // The vice principal sees the profile but may not take personal data away.
    $vp = $this->makeUser('Rajesh Kumar', '9840055555');
    $this->grant($vp, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($vp, $this->chennai, ['vice_principal']);
    $this->signIn(self::HOST_CHENNAI, '9840055555')->get('/api/v1/students/export')->assertForbidden();
});

it('gives the basic view name, photo, class and roll, and nothing else of the profile', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = listSetup($priya);

    $nurse = $this->makeUser('Sister Mary Joseph', '9840066666');
    $this->grant($nurse, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($nurse, $this->chennai, ['nurse']);
    $mary = $this->signIn(self::HOST_CHENNAI, '9840066666');

    expect($mary->get('/api/v1/me')->json('data.permissions'))->toContain('students.basic.view')->not->toContain('students.profile.view');

    $list = $mary->get('/api/v1/students?search=Kavya')->assertOk()->json('data');
    expect($list)->toHaveCount(1)->and($list[0])->toMatchArray(['name' => 'Kavya Murugan', 'section' => 'Class 6 A', 'date_of_birth' => null]);
    // Finding students by a detail of the profile is reading it: refused.
    $mary->get('/api/v1/students?category=sc')->assertForbidden();
    $mary->get('/api/v1/students?search=12345678901')->assertOk()->assertJsonCount(0, 'data');

    $page = $mary->get("/api/v1/students/{$ids['kavya']}")->assertOk()->json('data');
    expect(array_keys($page))->toEqualCanonicalizing(['id', 'admission_no', 'full_name', 'name_local', 'gender', 'status', 'photo', 'enrollments', 'basic'])
        ->and(array_keys($page['enrollments'][0]))->toEqualCanonicalizing(['id', 'year', 'section', 'status']);

    // The rest of the student stays closed; her medical details are hers to see.
    $mary->get("/api/v1/students/{$ids['kavya']}/documents")->assertForbidden();
    $mary->get('/api/v1/students/export')->assertForbidden();
    $mary->put("/api/v1/students/{$ids['kavya']}", ['full_name' => 'K'])->assertForbidden();
    $mary->get("/api/v1/students/{$ids['kavya']}/medical")->assertOk();

    // The cashier and the receptionist also see guardians; a teacher without a role sees nothing.
    $cashier = $this->makeUser('Murali Krishnan', '9840077777');
    $this->grant($cashier, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($cashier, $this->chennai, ['cashier']);
    expect($this->signIn(self::HOST_CHENNAI, '9840077777')->get('/api/v1/me')->json('data.permissions'))->toContain('students.basic.view', 'guardians.profile.view');

    $nobody = $this->makeUser('Divya Krishnan', '9840011111');
    $this->grant($nobody, MemberType::Staff, school: $this->chennai);
    $this->signIn(self::HOST_CHENNAI, '9840011111')->get('/api/v1/students')->assertForbidden();
});
