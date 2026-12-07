<?php

use App\Platform\Identity\Models\Membership;
use App\Platform\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\Browser;

/*
| Staff sign-ins and what teachers see of their own (decision 103, Phase 2 M3 part D).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
});

/** A role of Chennai by its name, as the screen offers it. */
function chennaiRoleId(Browser $browser, string $staff, string $name): string
{
    return collect($browser->get("/api/v1/staff/{$staff}/sign-in")->json('data.choices'))->firstWhere('name', $name)['id'];
}

/**
 * Class 6 A and B and Class 7 A in 2026-27 with English, a student in each, a teacher who is
 * class teacher of 6 A and teaches English in 6 B, and another teacher. Returns public IDs.
 *
 * @return array<string, string>
 */
function teacherSetup(Browser $browser): array
{
    $browser->post('/api/v1/structure/classes/presets', ['from' => '6', 'to' => '7'])->assertCreated();
    $classes = collect($browser->get('/api/v1/structure/classes')->json('data'))->pluck('id', 'name');
    $year = $browser->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $browser->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $classes['Class 6'], 'names' => ['A', 'B'], 'medium' => 'en'])->assertCreated();
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $classes['Class 7'], 'names' => ['A'], 'medium' => 'en'])->assertCreated();
    $english = $browser->post('/api/v1/structure/subjects', ['name' => 'English', 'kind' => 'language'])->assertCreated()->json('data.id');
    $browser->put("/api/v1/academic-years/{$year}/class-subjects", ['school_class_id' => $classes['Class 6'], 'subjects' => [['subject_id' => $english]]])->assertOk();
    $sections = collect($browser->get('/api/v1/students/choices')->json('data.years.0.sections'))->pluck('id', 'label');
    $admit = fn (string $name, string $section) => $browser->post('/api/v1/students', ['section' => $sections[$section], 'admission_date' => '2026-06-01', 'full_name' => $name, 'date_of_birth' => '2015-03-14', 'gender' => 'female'])->assertCreated()->json('data.id');
    $ids = ['kavya' => $admit('Kavya Murugan', 'Class 6 A'), 'nila' => $admit('Nila Ramesh', 'Class 6 B'), 'meena' => $admit('Meena Arul', 'Class 7 A')];
    $browser->post("/api/v1/guardians/students/{$ids['kavya']}", ['relation' => 'father', 'new' => ['full_name' => 'R. Murugan', 'mobile' => '98400 12345', 'language' => 'ta']])->assertCreated();
    $browser->post("/api/v1/guardians/students/{$ids['nila']}", ['relation' => 'father', 'new' => ['full_name' => 'K. Ramesh', 'mobile' => '98400 54321', 'language' => 'ta']])->assertCreated();
    $ids['divya'] = $browser->post('/api/v1/staff', ['full_name' => 'Divya Krishnan', 'gender' => 'female', 'staff_type' => 'teaching', 'joined_on' => '2018-06-01', 'mobile' => '98400 11111'])->assertCreated()->json('data.id');
    $teaching = collect($browser->get('/api/v1/teaching')->json('data.sections'))->pluck('id', 'label');
    $browser->put("/api/v1/teaching/sections/{$teaching['Class 6 A']}", ['class_teacher' => $ids['divya']])->assertOk();
    $browser->put("/api/v1/teaching/sections/{$teaching['Class 6 B']}", ['subjects' => [$english => $ids['divya']]])->assertOk();

    return $ids;
}

it('gives a teacher a sign-in with a role, invites her to choose a password, and she sees her own record', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = teacherSetup($priya);
    expect($priya->get("/api/v1/staff/{$ids['divya']}/sign-in")->json('data'))->toMatchArray(['status' => 'none', 'contact' => '+919840011111', 'can_manage' => true]);

    $priya->post("/api/v1/staff/{$ids['divya']}/sign-in", ['roles' => []])->assertStatus(422)->assertJsonValidationErrors('roles');
    // Nobody gives what they do not hold: the Accountant role sees PAN and bank (decision 101).
    $priya->post("/api/v1/staff/{$ids['divya']}/sign-in", ['roles' => [chennaiRoleId($priya, $ids['divya'], 'Accountant')]])->assertStatus(422)->assertJsonValidationErrors('roles');

    $given = $priya->post("/api/v1/staff/{$ids['divya']}/sign-in", ['roles' => [chennaiRoleId($priya, $ids['divya'], 'Class Teacher')]])->assertCreated()->json('data');
    expect($given)->toMatchArray(['status' => 'active', 'login' => '+919840011111', 'has_password' => false, 'roles' => [['id' => chennaiRoleId($priya, $ids['divya'], 'Class Teacher'), 'name' => 'Class Teacher']]]);

    // The invitation sets a first password, then she signs in at her school.
    $divya = User::on('platform')->where('mobile', '+919840011111')->sole();
    $invitation = $this->notifier->invitations[$divya->id];
    expect($invitation['school'])->toBe('Sri Vidya Matriculation School, Chennai')->and($invitation['hours'])->toBe(72)
        ->and($invitation['url'])->toStartWith('http://sri-vidya-chennai.');
    parse_str((string) parse_url($invitation['url'], PHP_URL_QUERY), $query);
    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/password/reset', ['token' => $query['token'], 'password' => 'Mango-Season-2027', 'password_confirmation' => 'Mango-Season-2027'])->assertOk();
    $teacher = $this->signIn(self::HOST_CHENNAI, '9840011111', 'Mango-Season-2027');
    expect($teacher->get('/api/v1/me')->json('data.permissions'))->toContain('students.own.view', 'guardians.own.view')->not->toContain('staff.profile.view');

    $mine = $teacher->get('/api/v1/staff/mine')->assertOk()->json('data');
    expect($mine)->toMatchArray(['full_name' => 'Divya Krishnan', 'staff_type' => 'teaching'])->not->toHaveKeys(['financial', 'custom_fields'])
        ->and($mine['teaching'])->toMatchArray(['class_teacher_of' => ['Class 6 A'], 'subjects' => [['subject' => 'English', 'section' => 'Class 6 B', 'periods' => null]]]);
    $teacher->get("/api/v1/staff/{$ids['divya']}")->assertForbidden();
    // The school admin, who has no staff record, has no record of her own.
    $priya->get('/api/v1/staff/mine')->assertNotFound();
});

it('shows a teacher only the students she teaches, and a class teacher her own sections\' guardians', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = teacherSetup($priya);
    $priya->post("/api/v1/staff/{$ids['divya']}/sign-in", ['roles' => [chennaiRoleId($priya, $ids['divya'], 'Class Teacher')]])->assertCreated();
    $divya = User::on('platform')->where('mobile', '+919840011111')->sole();
    DB::connection('owner')->table('users')->where('id', $divya->id)->update(['password' => Hash::make(self::PASSWORD)]);
    $teacher = $this->signIn(self::HOST_CHENNAI, '9840011111');

    $names = collect($teacher->get('/api/v1/students')->assertOk()->json('data'))->pluck('name')->sort()->values()->all();
    expect($names)->toBe(['Kavya Murugan', 'Nila Ramesh'])
        ->and(collect($teacher->get('/api/v1/students/choices')->json('data.years.0.sections'))->pluck('label')->all())->toBe(['Class 6 A', 'Class 6 B']);
    $teacher->get("/api/v1/students/{$ids['kavya']}")->assertOk()->assertJsonPath('data.own', true)->assertJsonPath('data.date_of_birth', '2015-03-14');
    $teacher->get("/api/v1/students/{$ids['meena']}")->assertNotFound();
    $teacher->get('/api/v1/students/export')->assertForbidden();
    $teacher->put("/api/v1/students/{$ids['kavya']}", ['full_name' => 'K'])->assertForbidden();

    // Guardians: her class teacher section's, not the section she only teaches English in.
    $teacher->get("/api/v1/guardians/students/{$ids['kavya']}")->assertOk()->assertJsonPath('data.guardians.0.guardian.full_name', 'R. Murugan');
    $teacher->get("/api/v1/guardians/students/{$ids['nila']}")->assertForbidden();

    // Taken off the class: she no longer sees it.
    $section = collect($priya->get('/api/v1/teaching')->json('data.sections'))->firstWhere('label', 'Class 6 A')['id'];
    $priya->put("/api/v1/teaching/sections/{$section}", ['class_teacher' => null])->assertOk();
    $teacher->get("/api/v1/students/{$ids['kavya']}")->assertNotFound();
});

it('links the person who already has the number, refuses two people, and ends the sign-in when she is relieved', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = teacherSetup($priya);
    $role = chennaiRoleId($priya, $ids['divya'], 'Subject Teacher');

    // Ramesh is a parent at Chennai: as a teacher he is the same person, with a second membership.
    $ramesh = $priya->post('/api/v1/staff', ['full_name' => 'Ramesh Kumar', 'gender' => 'male', 'staff_type' => 'teaching', 'joined_on' => '2024-06-01', 'mobile' => '91234 56780'])->json('data.id');
    $priya->post("/api/v1/staff/{$ramesh}/sign-in", ['roles' => [$role]])->assertCreated()->assertJsonPath('data.has_password', false);
    expect(User::on('platform')->where('mobile', '+919123456780')->count())->toBe(1)
        ->and(Membership::on('platform')->where('user_id', $this->ramesh->id)->pluck('member_type')->map->value->sort()->values()->all())->toBe(['guardian', 'staff']);

    // A number of one person and an email of another.
    $mixed = $priya->post('/api/v1/staff', ['full_name' => 'Priya R', 'gender' => 'female', 'staff_type' => 'teaching', 'joined_on' => '2024-06-01', 'mobile' => '91234 56780', 'email' => 'priya@srividya.example'])->json('data.id');
    $priya->post("/api/v1/staff/{$mixed}/sign-in", ['roles' => [$role]])->assertStatus(422)->assertJsonValidationErrors('staff');
    $none = $priya->post('/api/v1/staff', ['full_name' => 'M. Raja', 'gender' => 'male', 'staff_type' => 'teaching', 'joined_on' => '2024-06-01'])->json('data.id');
    $priya->post("/api/v1/staff/{$none}/sign-in", ['roles' => [$role]])->assertStatus(422)->assertJsonValidationErrors('staff');

    // Relieved: the sign-in ends; sent again, refused.
    $priya->post("/api/v1/staff/{$ids['divya']}/sign-in", ['roles' => [$role]])->assertCreated();
    $priya->post("/api/v1/staff/{$ids['divya']}/relieve", ['relieved_on' => '2026-11-30', 'reason' => 'Moved to Coimbatore'])->assertOk();
    expect($priya->get("/api/v1/staff/{$ids['divya']}/sign-in")->json('data.status'))->toBe('ended');
    $priya->post("/api/v1/staff/{$ids['divya']}/sign-in/invite")->assertStatus(422);
    expect(DB::connection('owner')->table('audit_logs')->where('event', 'staff.sign_in_ended')->value('reason'))->toBe('Moved to Coimbatore');
});
