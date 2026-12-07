<?php

use App\Modules\Students\Support\AadhaarNumber;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Browser;

/*
| The full Aadhaar number, where the school switches it on in Settings → Modules (decision 96,
| part D2). Off, only the last four digits are kept (SPEC, Compliance).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
});

/** Chennai's 2026-27 with Class 6 A. Returns the section's public ID. */
function aadhaarSection(Browser $browser): string
{
    $browser->post('/api/v1/structure/classes/presets', ['from' => '6', 'to' => '6'])->assertCreated();
    $six = $browser->get('/api/v1/structure/classes')->json('data.0.id');
    $year = $browser->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $browser->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $six, 'names' => ['A'], 'medium' => 'en'])->assertCreated();

    return $browser->get('/api/v1/students/choices')->json('data.years.0.sections.0.id');
}

/** @return array<string, mixed> */
function aadhaarStudent(string $section, string $name, array $more = []): array
{
    return ['section' => $section, 'admission_date' => '2026-06-01', 'full_name' => $name, 'date_of_birth' => '2015-03-14', 'gender' => 'female', ...$more];
}

/** A number UIDAI could have issued: eleven digits and their check digit. */
function anAadhaar(string $eleven): string
{
    return $eleven.AadhaarNumber::checkDigit($eleven);
}

it('keeps only the last four digits until the school switches the full number on', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $section = aadhaarSection($priya);

    $me = $priya->get('/api/v1/me')->assertOk();
    expect($me->json('data.features.modules'))->toBeTrue()
        ->and($me->json('data.features.full_aadhaar'))->toBeFalse()
        ->and($me->json('data.permissions'))->not->toContain('students.aadhaar.view_full');

    // Settings → Modules offers it, under Students.
    $part = collect($priya->get('/api/v1/school/modules')->assertOk()->json('data'))->firstWhere('key', 'full_aadhaar');
    expect($part)->toMatchArray(['kind' => 'part', 'module' => 'students', 'on' => false, 'available' => true, 'missing' => []]);

    $priya->post('/api/v1/students', aadhaarStudent($section, 'Kavya Murugan', ['aadhaar' => anAadhaar('23456789123')]))
        ->assertStatus(422)->assertJsonValidationErrors('aadhaar');
    $kavya = $priya->post('/api/v1/students', aadhaarStudent($section, 'Kavya Murugan', ['aadhaar_last4' => '4821']))->assertCreated()
        ->assertJsonPath('data.aadhaar_full', false)->json('data.id');
    $priya->get("/api/v1/students/{$kavya}/aadhaar")->assertForbidden();
});

it('keeps the full number encrypted, shows it only to the school admin, and logs every look', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $section = aadhaarSection($priya);
    $priya->post('/api/v1/school/modules/full_aadhaar/on')->assertOk()->assertJsonPath('data.switched_on', ['full_aadhaar']);

    expect($priya->get('/api/v1/me')->json('data.permissions'))->toContain('students.aadhaar.view_full');

    // A mistyped digit is caught by the check digit; spaces as on the card are fine.
    $number = anAadhaar('23456789123');
    $wrong = substr($number, 0, 5).((int) $number[5] + 1) % 10 .substr($number, 6);
    $priya->post('/api/v1/students', aadhaarStudent($section, 'Kavya Murugan', ['aadhaar' => $wrong]))->assertStatus(422)->assertJsonValidationErrors('aadhaar');
    $priya->post('/api/v1/students', aadhaarStudent($section, 'Kavya Murugan', ['aadhaar' => '1234 5678 9012']))->assertStatus(422)->assertJsonValidationErrors('aadhaar');
    $spaced = AadhaarNumber::format($number);
    $kavya = $priya->post('/api/v1/students', aadhaarStudent($section, 'Kavya Murugan', ['aadhaar' => $spaced, 'aadhaar_last4' => '0000']))->assertCreated()
        ->assertJsonPath('data.aadhaar_last4', substr($number, -4))
        ->assertJsonPath('data.aadhaar_full', true)
        ->assertJsonMissingPath('data.aadhaar')->json('data.id');

    // Encrypted in the database; the admission is logged with the number hidden.
    $raw = DB::connection('owner')->table('students')->where('ulid', $kavya)->sole();
    expect($raw->aadhaar_no)->not->toContain(substr($number, 0, 8))
        ->and($raw->aadhaar_no_hash)->toBe(AadhaarNumber::hash($number));
    $log = DB::connection('owner')->table('audit_logs')->where('event', 'student.created')->sole();
    expect($log->new_values)->not->toContain(substr($number, 0, 8))->toContain('[hidden]');

    // Another student of the school cannot have the same number.
    $priya->post('/api/v1/students', aadhaarStudent($section, 'Nila Selvam', ['aadhaar' => $number]))->assertStatus(422)->assertJsonValidationErrors('aadhaar');

    // Shown whole only when asked for, each look logged with who looked.
    $priya->get("/api/v1/students/{$kavya}/aadhaar")->assertOk()->assertJsonPath('data.aadhaar', $spaced);
    $views = DB::connection('owner')->table('audit_logs')->where('event', 'student.aadhaar_viewed')->get();
    expect($views)->toHaveCount(1)->and($views[0]->user_id)->toBe($this->priya->id)->and($views[0]->subject_label)->toBe('Kavya Murugan (0001)');

    // The principal manages the school but does not see the number whole.
    $principal = $this->makeUser('Meenakshi Sundaram', '9840044444');
    $this->grant($principal, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($principal, $this->chennai, ['principal']);
    $this->signIn(self::HOST_CHENNAI, '9840044444')->get("/api/v1/students/{$kavya}/aadhaar")->assertForbidden();

    // A student with only the last four digits has no full number to show.
    $nila = $priya->post('/api/v1/students', aadhaarStudent($section, 'Nila Selvam', ['aadhaar_last4' => '1234']))->assertCreated()->json('data.id');
    $priya->get("/api/v1/students/{$nila}/aadhaar")->assertNotFound();
});

it('keeps the full number through other changes, forgets it with its last four digits, and hides it while switched off', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $section = aadhaarSection($priya);
    $priya->post('/api/v1/school/modules/full_aadhaar/on')->assertOk();
    $number = anAadhaar('34567891234');
    $student = $priya->post('/api/v1/students', aadhaarStudent($section, 'Kavya Murugan', ['aadhaar' => $number]))->assertCreated()->json('data');
    $edit = fn (array $changes) => $priya->put("/api/v1/students/{$student['id']}", [...aadhaarStudent($section, 'Kavya Murugan'), 'aadhaar_last4' => substr($number, -4), ...$changes]);

    // The form sends the last four digits back unchanged: the full number stays.
    $edit(['blood_group' => 'O+'])->assertOk()->assertJsonPath('data.aadhaar_full', true);

    // Switched off: hidden and not shown to anyone, but kept.
    $priya->post('/api/v1/school/modules/full_aadhaar/off', ['reason' => 'Our trust keeps only the last four digits'])->assertOk();
    expect($priya->get('/api/v1/me')->json('data.permissions'))->not->toContain('students.aadhaar.view_full');
    $priya->get("/api/v1/students/{$student['id']}")->assertOk()->assertJsonPath('data.aadhaar_full', false);
    $priya->get("/api/v1/students/{$student['id']}/aadhaar")->assertForbidden();
    $edit(['aadhaar' => anAadhaar('45678912345')])->assertStatus(422)->assertJsonValidationErrors('aadhaar');

    // Switched on again, it is there as it was.
    $priya->post('/api/v1/school/modules/full_aadhaar/on')->assertOk();
    $priya->get("/api/v1/students/{$student['id']}/aadhaar")->assertOk()->assertJsonPath('data.aadhaar', AadhaarNumber::format($number));

    // A new whole number replaces it; clearing the last four digits removes the number entirely.
    $other = anAadhaar('45678912345');
    $edit(['aadhaar' => $other])->assertOk()->assertJsonPath('data.aadhaar_last4', substr($other, -4));
    $edit(['aadhaar_last4' => null])->assertOk()->assertJsonPath('data.aadhaar_last4', null)->assertJsonPath('data.aadhaar_full', false);
    $raw = DB::connection('owner')->table('students')->where('ulid', $student['id'])->sole();
    expect($raw->aadhaar_no)->toBeNull()->and($raw->aadhaar_no_hash)->toBeNull();

    // The database refuses a full number without its hash or its last four digits.
    expect(fn () => DB::connection('owner')->table('students')->where('ulid', $student['id'])->update(['aadhaar_no' => 'x']))->toThrow(QueryException::class);
});

it('lets only those whose own roles hold the full number give a role with it, even while it is switched off', function () {
    $roleId = fn (Browser $browser, string $name) => collect($browser->get('/api/v1/access/roles')->assertOk()->json('data'))->firstWhere('name', $name)['id'];
    $ganesh = $this->makeUser('Ganesh Iyer', '9840033333');
    $member = $this->grant($ganesh, MemberType::Staff, school: $this->chennai);

    // The principal manages roles, but her own roles do not show the number whole.
    $principal = $this->makeUser('Meenakshi Sundaram', '9840044444');
    $this->grant($principal, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($principal, $this->chennai, ['principal']);
    $meenakshi = $this->signIn(self::HOST_CHENNAI, '9840044444');
    $meenakshi->put("/api/v1/access/members/{$member->ulid}/roles", ['roles' => [$roleId($meenakshi, 'School Admin')]])
        ->assertStatus(422)->assertJsonValidationErrors('roles');

    // The school admin's role does, though the school keeps only the last four digits.
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->put("/api/v1/access/members/{$member->ulid}/roles", ['roles' => [$roleId($priya, 'School Admin')]])->assertOk();
});
