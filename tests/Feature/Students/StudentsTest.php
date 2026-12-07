<?php

use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Browser;

/*
| Students: the profile, admission into a section, the admission number (decision 90, part A).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin', 'principal']);
});

/** Chennai's Classes 6 and 7 with sections A and B in 2026-27 (active). Returns section IDs by label, and the year. */
function studentSetup(Browser $browser): array
{
    $browser->post('/api/v1/structure/classes/presets', ['from' => '6', 'to' => '7'])->assertCreated();
    $classes = collect($browser->get('/api/v1/structure/classes')->json('data'))->pluck('id', 'code');
    $year = $browser->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $browser->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    foreach (['6', '7'] as $code) {
        $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $classes[$code], 'names' => ['A', 'B'], 'medium' => 'en'])->assertCreated();
    }
    $sections = collect($browser->get('/api/v1/students/choices')->assertOk()->json('data.years.0.sections'))->pluck('id', 'label')->all();

    return ['year' => $year, ...$sections];
}

/** @return array<string, mixed> */
function kavya(string $section, array $overrides = []): array
{
    return [
        'section' => $section,
        'admission_date' => '2026-06-01',
        'full_name' => 'Kavya Murugan',
        'date_of_birth' => '2015-03-14',
        'gender' => 'female',
        'blood_group' => 'B+',
        'category' => 'obc',
        'religion' => 'hindu',
        'community' => 'BC',
        'mother_tongue' => 'Tamil',
        'aadhaar_last4' => '4821',
        'apaar_id' => '1234 5678 9012',
        'is_single_girl_child' => true,
        'address' => ['line' => '12, Gandhi Street, T. Nagar', 'city' => 'Chennai', 'state' => '33', 'pin_code' => '600017'],
        'previous_school' => ['name' => 'Sunbeam Matriculation School', 'last_class' => 'Class 5'],
        ...$overrides,
    ];
}

function studentPhoto(Browser $browser): string
{
    $client = Storage::disk('files')->getClient();
    $bucket = config('filesystems.disks.files.bucket');
    if (! $client->doesBucketExistV2($bucket)) {
        $client->createBucket(['Bucket' => $bucket]);
    }
    $image = imagecreatetruecolor(120, 160);
    imagefilledrectangle($image, 0, 0, 120, 160, imagecolorallocate($image, 200, 160, 120));
    ob_start();
    imagepng($image);
    $bytes = (string) ob_get_clean();

    $start = $browser->post('/api/v1/files', ['category' => 'students.photo', 'name' => 'kavya.png', 'size' => strlen($bytes), 'type' => 'image/png'])->assertCreated();
    Http::withHeaders($start->json('upload.headers'))->withBody($bytes, 'image/png')->put($start->json('upload.url'))->throw();
    $id = $start->json('data.id');
    $browser->post("/api/v1/files/{$id}/confirm")->assertOk();

    return $id;
}

it('admits a student into a section with the next admission number, and lists the year by class and name', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = studentSetup($priya);

    $kavya = $priya->post('/api/v1/students', kavya($ids['Class 6 A'], ['name_local' => 'காவ்யா முருகன்']))->assertCreated()
        ->assertJsonPath('data.admission_no', '0001')
        ->assertJsonPath('data.admitted_class', 'Class 6')
        ->assertJsonPath('data.apaar_id', '123456789012')
        ->assertJsonPath('data.address.state_name', 'Tamil Nadu')
        ->assertJsonPath('data.enrollments.0.section.label', 'Class 6 A')
        ->assertJsonPath('data.enrollments.0.joined_on', '2026-06-01')
        ->assertJsonPath('data.status', 'active');

    // A student admitted years ago, moved in with their own number, joined this year on its first day.
    $priya->post('/api/v1/students', kavya($ids['Class 7 B'], ['full_name' => 'Arjun Senthil', 'gender' => 'male', 'admission_no' => 'SV/2019/0042', 'admission_date' => '2019-06-03', 'date_of_birth' => '2014-01-20', 'apaar_id' => null, 'is_single_girl_child' => false]))
        ->assertCreated()->assertJsonPath('data.admission_no', 'SV/2019/0042')->assertJsonPath('data.enrollments.0.joined_on', '2026-06-01');

    // A number typed by hand is skipped by the series.
    $priya->post('/api/v1/students', kavya($ids['Class 6 B'], ['full_name' => 'Divya Rajan', 'admission_no' => '0002', 'apaar_id' => null]))->assertCreated();
    $priya->post('/api/v1/students', kavya($ids['Class 6 A'], ['full_name' => 'Ananya Iyer', 'apaar_id' => null]))->assertCreated()->assertJsonPath('data.admission_no', '0003');
    $priya->post('/api/v1/students', kavya($ids['Class 6 A'], ['full_name' => 'Harini', 'admission_no' => 'sv/2019/0042', 'apaar_id' => null]))
        ->assertStatus(422)->assertJsonValidationErrors(['admission_no' => __('students.admission_no_taken', ['number' => 'sv/2019/0042'])]);
    $priya->post('/api/v1/students', kavya($ids['Class 6 A'], ['full_name' => 'Harini']))
        ->assertStatus(422)->assertJsonValidationErrors(['apaar_id' => __('students.taken.apaar_id')]);

    $list = $priya->get('/api/v1/students')->assertOk();
    expect(array_column($list->json('data'), 'name'))->toBe(['Ananya Iyer', 'Kavya Murugan', 'Divya Rajan', 'Arjun Senthil'])
        ->and(array_column($list->json('data'), 'section'))->toBe(['Class 6 A', 'Class 6 A', 'Class 6 B', 'Class 7 B'])
        ->and($list->json('meta.total'))->toBe(4);
    expect(array_column($priya->get("/api/v1/students?section={$ids['Class 6 A']}")->json('data'), 'name'))->toBe(['Ananya Iyer', 'Kavya Murugan']);
    expect(array_column($priya->get('/api/v1/students?search=murug')->json('data'), 'name'))->toBe(['Kavya Murugan']);
    expect(array_column($priya->get('/api/v1/students?search='.urlencode('காவ்யா'))->json('data'), 'name'))->toBe(['Kavya Murugan']);
    expect(array_column($priya->get('/api/v1/students?search=SV/2019/0042')->json('data'), 'name'))->toBe(['Arjun Senthil']);

    $log = DB::connection('owner')->table('audit_logs')->where('event', 'student.created')->where('subject_label', 'Kavya Murugan (0001)')->sole();
    expect(json_decode($log->new_values, true))->toMatchArray(['full_name' => 'Kavya Murugan', 'aadhaar_last4' => '4821']);
    expect(DB::connection('owner')->table('audit_logs')->where('event', 'student_enrollment.created')->count())->toBe(4);
    expect($kavya->json('data.id'))->toBeString();
});

it('checks the profile and the section it is admitted into', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = studentSetup($priya);

    $priya->post('/api/v1/students', kavya($ids['Class 6 A'], ['date_of_birth' => '2026-07-01', 'aadhaar_last4' => '12', 'apaar_id' => '12345', 'pen' => 'ABC', 'gender' => 'boy', 'address' => ['pin_code' => '060001']]))
        ->assertStatus(422)->assertJsonValidationErrors(['date_of_birth', 'aadhaar_last4', 'apaar_id', 'pen', 'gender', 'address.pin_code']);
    $priya->post('/api/v1/students', kavya($ids['Class 6 A'], ['gender' => 'male']))
        ->assertStatus(422)->assertJsonValidationErrors(['is_single_girl_child' => __('students.single_girl_child')]);
    $priya->post('/api/v1/students', kavya($ids['Class 6 A'], ['address' => ['state' => '99']]))
        ->assertStatus(422)->assertJsonValidationErrors(['address.state' => __('students.state_unknown')]);
    $priya->post('/api/v1/students', kavya($ids['Class 6 A'], ['admission_date' => '2027-05-02']))
        ->assertStatus(422)->assertJsonValidationErrors(['admission_date' => __('students.admitted_after_year', ['year' => '2026-27'])]);
    $priya->post('/api/v1/students', kavya('01JDZZZZZZZZZZZZZZZZZZZZZZ'))
        ->assertStatus(422)->assertJsonValidationErrors(['section' => __('students.section_unknown')]);

    // No student goes into an archived section, and a section with students is not archived.
    $priya->post("/api/v1/sections/{$ids['Class 7 A']}/archive")->assertOk();
    $priya->post('/api/v1/students', kavya($ids['Class 7 A']))
        ->assertStatus(422)->assertJsonValidationErrors(['section' => __('students.section_archived', ['section' => 'Class 7 A'])]);
    $priya->post('/api/v1/students', kavya($ids['Class 6 A']))->assertCreated();
    $priya->post("/api/v1/sections/{$ids['Class 6 A']}/archive")
        ->assertStatus(422)->assertJsonValidationErrors(['section' => __('school_setup.sections.has_students', ['section' => 'Class 6 A of 2026-27'])]);
    expect(DB::connection('owner')->table('students')->count())->toBe(1);
});

it('changes a student\'s details and photo, logging only what changed, custom fields one by one', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = studentSetup($priya);
    $priya->post('/api/v1/custom-fields/student', ['key' => 'emis_bus', 'label' => 'Comes by school bus', 'type' => 'yes_no'])->assertCreated();
    $priya->post('/api/v1/custom-fields/student', ['key' => 'caste_certificate_no', 'label' => 'Community certificate number', 'type' => 'text', 'is_sensitive' => true])->assertCreated();

    $id = $priya->post('/api/v1/students', kavya($ids['Class 6 A'], ['custom_fields' => ['emis_bus' => true, 'caste_certificate_no' => 'TN/CHN/2021/55123']]))->assertCreated()->json('data.id');
    $photo = studentPhoto($priya);
    $form = kavya($ids['Class 6 A'], ['name_local' => 'காவ்யா முருகன்', 'blood_group' => 'O+', 'photo' => $photo, 'custom_fields' => ['emis_bus' => false]]);
    unset($form['section']);
    $saved = $priya->put("/api/v1/students/{$id}", $form)->assertOk()
        ->assertJsonPath('data.name_local', 'காவ்யா முருகன்')
        ->assertJsonPath('data.photo.id', $photo)
        ->assertJsonPath('data.custom_fields', ['emis_bus' => false, 'caste_certificate_no' => 'TN/CHN/2021/55123']);
    expect($saved->json('data.photo.url'))->toBeString();

    $log = DB::connection('owner')->table('audit_logs')->where('event', 'student.updated')->sole();
    expect(json_decode($log->new_values, true))->toBe(['name_local' => 'காவ்யா முருகன்', 'blood_group' => 'O+', 'photo_file_id' => DB::connection('owner')->table('files')->where('ulid', $photo)->value('id'), 'custom_fields.emis_bus' => false]);

    // Someone else's upload, or a branding picture, is not a student's photo.
    $priya->put("/api/v1/students/{$id}", [...$form, 'photo' => '01JDZZZZZZZZZZZZZZZZZZZZZZ'])
        ->assertStatus(422)->assertJsonValidationErrors(['photo' => __('students.photo_invalid')]);

    // The Vice Principal changes details but does not see sensitive fields, and cannot clear them.
    $vice = $this->makeUser('Lalitha Venkat', '9840033333');
    $this->grant($vice, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($vice, $this->chennai, ['vice_principal']);
    $browser = $this->signIn(self::HOST_CHENNAI, '9840033333');
    $browser->get("/api/v1/students/{$id}")->assertOk()->assertJsonPath('data.custom_fields', ['emis_bus' => false]);
    $browser->put("/api/v1/students/{$id}", [...$form, 'community' => 'MBC', 'custom_fields' => ['caste_certificate_no' => null]])->assertOk();
    expect($priya->get("/api/v1/students/{$id}")->json('data.custom_fields.caste_certificate_no'))->toBe('TN/CHN/2021/55123');
    $browser->post('/api/v1/students', kavya($ids['Class 6 B']))->assertForbidden();
});

it('lets only the roles of the matrix see and admit students', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = studentSetup($priya);
    $id = $priya->post('/api/v1/students', kavya($ids['Class 6 A']))->assertCreated()->json('data.id');

    $accountant = $this->makeUser('Suresh Babu', '9840044444');
    $this->grant($accountant, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($accountant, $this->chennai, ['accountant']);
    $browser = $this->signIn(self::HOST_CHENNAI, '9840044444');
    $browser->get('/api/v1/students')->assertOk()->assertJsonPath('meta.total', 1);
    $browser->get("/api/v1/students/{$id}")->assertOk();
    $browser->put("/api/v1/students/{$id}", kavya($ids['Class 6 A']))->assertForbidden();

    // A class teacher sees the students she teaches (decision 103): with no staff record or class, none.
    $teacher = $this->makeUser('Divya Krishnan', '9840011111');
    $this->grant($teacher, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($teacher, $this->chennai, ['class_teacher']);
    $this->signIn(self::HOST_CHENNAI, '9840011111')->get('/api/v1/students')->assertOk()->assertJsonPath('meta.total', 0);

    // Another school sees none of them.
    $this->giveRoles($this->arun, $this->coimbatore, ['principal']);
    $arun = $this->signIn(self::HOST_COIMBATORE, '9988776655');
    $arun->get('/api/v1/students')->assertOk()->assertJsonPath('data', []);
    $arun->get("/api/v1/students/{$id}")->assertNotFound();
});

it('never deletes a student or an enrollment, and freezes a closed year\'s enrollments', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = studentSetup($priya);
    $priya->post('/api/v1/students', kavya($ids['Class 6 A']))->assertCreated();

    $this->inSchool($this->chennai, function () use ($ids) {
        expect(fn () => DB::connection('tenant')->table('students')->delete())->toThrow(QueryException::class);
        expect(fn () => DB::connection('tenant')->table('student_enrollments')->delete())->toThrow(QueryException::class);
        $sectionB = DB::connection('tenant')->table('sections')->where('ulid', $ids['Class 7 B'])->value('id');
        // A section of another class is refused.
        expect(fn () => DB::connection('tenant')->table('student_enrollments')->update(['section_id' => $sectionB]))->toThrow(QueryException::class, 'its own year, class and stream');
    });

    $next = $priya->post('/api/v1/academic-years', ['name' => '2027-28', 'starts_on' => '2027-06-01', 'ends_on' => '2028-04-30'])->json('data.id');
    $priya->post("/api/v1/academic-years/{$next}/activate")->assertOk();
    $priya->post("/api/v1/academic-years/{$next}/make-current")->assertOk();
    $priya->post("/api/v1/academic-years/{$ids['year']}/close")->assertOk();
    $this->inSchool($this->chennai, function () {
        expect(fn () => DB::connection('tenant')->table('student_enrollments')->update(['joined_on' => '2026-06-02']))->toThrow(QueryException::class, 'closed academic year');
    });
    $priya->post('/api/v1/students', kavya($ids['Class 6 B'], ['full_name' => 'Ananya Iyer', 'apaar_id' => null]))
        ->assertStatus(422)->assertJsonValidationErrors(['section' => __('students.year_closed', ['year' => '2026-27'])]);
    // The list still shows the closed year when asked for it.
    expect($priya->get("/api/v1/students?year={$ids['year']}")->json('meta.total'))->toBe(1);
});
