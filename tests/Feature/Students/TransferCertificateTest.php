<?php

use App\Modules\Guardians\Contracts\StudentGuardians;
use App\Modules\Students\Models\Student;
use App\Platform\Documents\Rendering\Gotenberg;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Support\Facades\DB;
use Tests\Support\Browser;
use Tests\Support\PdfFonts;
use Tests\Support\RecordingGotenberg;
use Tests\TestCase;

/*
| Transfer certificates (decision 107, Phase 2 M5 part B): asked for by the office, approved by
| the Principal, numbered and printed in English, Tamil or Hindi, cancelled only with approval.
| Prints through the real PDF service (docker compose).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $this->travelTo(now()->setDate(2026, 12, 7)->setTime(10, 0));
    $this->gotenberg = new RecordingGotenberg;
    app()->instance(Gotenberg::class, $this->gotenberg);
});

/** Chennai's 2026-27 with Class 6 A and B; Kavya and Nila in 6 A, with their fathers. Returns their IDs. */
function tcSetup(TestCase $t, Browser $browser): array
{
    $browser->post('/api/v1/structure/classes/presets', ['from' => '6', 'to' => '6'])->assertCreated();
    $six = $browser->get('/api/v1/structure/classes')->json('data.0.id');
    $year = $browser->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $browser->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $six, 'names' => ['A', 'B'], 'medium' => 'en'])->assertCreated();
    $sections = collect($browser->get('/api/v1/students/choices')->json('data.years.0.sections'))->pluck('id', 'label');
    $admit = fn (string $name, string $father) => tap($browser->post('/api/v1/students', ['section' => $sections['Class 6 A'], 'admission_date' => '2026-06-01', 'full_name' => $name,
        'date_of_birth' => '2015-03-14', 'gender' => 'female', 'religion' => 'hindu', 'category' => 'obc', 'state_student_id' => '3302150412'])->assertCreated()->json('data.id'),
        fn (string $id) => (fn () => $this->inSchool($this->chennai, fn () => app(StudentGuardians::class)
            ->link(Student::query()->where('ulid', $id)->firstOrFail(), ['full_name' => $father, 'mobile' => null], 'father')))->call($t));

    return ['kavya' => $admit('Kavya M', 'R. Murugan'), 'nila' => $admit('Nila R', 'K. Ramesh'), '6B' => $sections['Class 6 B']];
}

function principalForTc(TestCase $t): Browser
{
    return (function () {
        $principal = $this->makeUser('Meenakshi Sundaram', '9840044444');
        $this->grant($principal, MemberType::Staff, school: $this->chennai);
        $this->giveRoles($principal, $this->chennai, ['principal']);

        return $this->signIn(self::HOST_CHENNAI, '9840044444');
    })->call($t);
}

/** Approves the one request waiting for the principal. */
function approveWaiting(Browser $principal): void
{
    $waiting = $principal->get('/api/v1/approvals?box=waiting')->json('data');
    expect($waiting)->toHaveCount(1);
    $principal->post("/api/v1/approvals/{$waiting[0]['id']}/approve")->assertOk();
}

const TC_FORM = ['language' => 'en', 'last_attended_on' => '2026-11-28', 'applied_on' => '2026-12-01', 'reason' => 'Family moving to Bengaluru',
    'going_to' => 'Kendriya Vidyalaya, Hebbal', 'conduct' => 'Good', 'promotion' => 'yes', 'working_days' => 112, 'days_present' => 106];

it('issues a TC only when the principal approves: numbered, printed from the records, the student transferred, and in the register', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = tcSetup($this, $priya);
    $principal = principalForTc($this);

    $priya->post("/api/v1/students/{$ids['kavya']}/transfer-certificates", [...TC_FORM, 'last_attended_on' => '2026-12-08'])->assertStatus(422)->assertJsonValidationErrors('last_attended_on');
    $priya->post("/api/v1/students/{$ids['kavya']}/transfer-certificates", [...TC_FORM, 'days_present' => 113])->assertStatus(422)->assertJsonValidationErrors('days_present');
    $asked = $priya->post("/api/v1/students/{$ids['kavya']}/transfer-certificates", TC_FORM)->assertCreated()->json();
    expect($asked['data'][0])->toMatchArray(['status' => 'pending', 'tc_no' => null, 'class' => 'Class 6 A', 'last_attended_on' => '2026-11-28'])
        ->and($asked['meta']['may_ask'])->toBeFalse();
    $priya->post("/api/v1/students/{$ids['kavya']}/transfer-certificates", TC_FORM)->assertStatus(422)->assertJsonValidationErrors('student');
    // Nothing happens before the approval.
    expect($priya->get("/api/v1/students/{$ids['kavya']}")->json('data.status'))->toBe('active')
        ->and($this->gotenberg->bodies)->toBe([]);

    $waiting = $principal->get('/api/v1/approvals?box=waiting')->json('data');
    expect($waiting[0]['title'])->toBe('Transfer certificate for Kavya M (0001)');
    $principal->get("/api/v1/approvals/{$waiting[0]['id']}")->assertJsonPath('data.payload', [
        'student' => 'Kavya M (0001)', 'tc_class' => 'Class 6 A', 'last_day' => '28/11/2026', 'reason' => 'Family moving to Bengaluru',
        'going_to' => 'Kendriya Vidyalaya, Hebbal', 'conduct' => 'Good', 'promotion' => 'Yes', 'language' => 'English',
    ]);
    $priya->post("/api/v1/approvals/{$waiting[0]['id']}/approve")->assertStatus(422);
    approveWaiting($principal);

    $page = $priya->get("/api/v1/students/{$ids['kavya']}")->json('data');
    expect($page['status'])->toBe('transferred')
        ->and($page['enrollments'][0])->toMatchArray(['status' => 'transferred_out', 'left_on' => '2026-11-28'])
        ->and($page['status_history'][0])->toMatchArray(['from' => 'active', 'to' => 'transferred', 'on' => '2026-11-28', 'by' => 'Meenakshi Sundaram']);
    $tc = $priya->get("/api/v1/students/{$ids['kavya']}/transfer-certificates")->json('data.0');
    expect($tc)->toMatchArray(['status' => 'issued', 'tc_no' => 'TC/0001', 'issued_on' => '2026-12-07']);

    // Printed from the records: names, father, date of birth in words, class, and the office's part.
    $page = $this->gotenberg->last();
    foreach (['TC No. TC/0001', 'Kavya M', 'R. Murugan', '14/03/2015', 'Fourteenth March Two Thousand Fifteen', 'Class 6 A (English medium)', 'Hindu', 'OBC', '106 of 112', '28/11/2026', 'Kendriya Vidyalaya, Hebbal', '3302150412'] as $text) {
        expect($page)->toContain($text);
    }
    $priya->get("/api/v1/documents/{$tc['document_id']}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $code = DB::connection('owner')->table('generated_documents')->value('verification_code');
    $this->browser(self::HOST_CHENNAI)->get("/api/v1/verify/{$code}")->assertJsonPath('data.status', 'genuine')->assertJsonPath('data.type_name', 'Transfer certificate')->assertJsonPath('data.number', 'TC/0001');

    // The register; the year's list no longer has her.
    expect(collect($priya->get('/api/v1/students/transfer-certificates')->json('data'))->pluck('tc_no')->all())->toBe(['TC/0001'])
        ->and(collect($priya->get('/api/v1/students')->json('data'))->pluck('name')->all())->toBe(['Nila R']);
});

it('prints a TC in Hindi for a student who has left, cancels it only with the principal\'s approval, and issues a corrected one with a new number', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = tcSetup($this, $priya);
    $principal = principalForTc($this);
    $priya->post("/api/v1/students/{$ids['nila']}/leave", ['status' => 'withdrawn', 'effective_on' => '2026-11-30', 'reason' => 'Moving to Delhi'])->assertOk();

    // The day she left is the last day, whatever is typed.
    $meta = $priya->get("/api/v1/students/{$ids['nila']}/transfer-certificates")->json('meta');
    expect($meta)->toBe(['may_ask' => true, 'last_attended_on' => '2026-11-30']);
    $priya->post("/api/v1/students/{$ids['nila']}/transfer-certificates", [...TC_FORM, 'language' => 'hi', 'last_attended_on' => null, 'reason' => 'दिल्ली स्थानांतरण'])->assertCreated();
    approveWaiting($principal);
    $tc = $priya->get("/api/v1/students/{$ids['nila']}/transfer-certificates")->json('data.0');
    expect($tc)->toMatchArray(['tc_no' => 'TC/0001', 'last_attended_on' => '2026-11-30', 'language' => 'hi'])
        ->and($priya->get("/api/v1/students/{$ids['nila']}")->json('data.status_history.0'))->toMatchArray(['from' => 'withdrawn', 'to' => 'transferred', 'on' => '2026-12-07'])
        ->and($priya->get("/api/v1/students/{$ids['nila']}")->json('data.enrollments.0'))->toMatchArray(['status' => 'transferred_out', 'left_on' => '2026-11-30']);

    // Hindi words, drawn with a Devanagari font rather than as boxes.
    expect($this->gotenberg->last())->toContain('स्थानांतरण प्रमाण-पत्र')->toContain('चौदह मार्च दो हज़ार पंद्रह')->toContain('अन्य पिछड़ा वर्ग (OBC)')->toContain('112 में से 106');
    $fonts = PdfFonts::read((string) $priya->get("/api/v1/documents/{$tc['document_id']}/pdf")->getContent());
    expect($fonts)->toHaveKey('NotoSansDevanagari-Regular')
        ->and(mb_str_split('स्थानंतरणमाप'))->each(fn ($letter) => $letter->toBeIn(mb_str_split($fonts['NotoSansDevanagari-Regular'])));

    // Not cancelled from the document itself; only through the TC, with approval.
    $priya->post("/api/v1/documents/{$tc['document_id']}/cancel", ['reason' => 'x'])->assertForbidden();
    $priya->post("/api/v1/students/transfer-certificates/{$tc['id']}/cancel", ['reason' => 'Date of birth wrong'])->assertOk()->assertJsonPath('data.status', 'cancel_pending');
    $priya->post("/api/v1/students/{$ids['nila']}/transfer-certificates", TC_FORM)->assertStatus(422)->assertJsonValidationErrors('student');
    approveWaiting($principal);
    $code = DB::connection('owner')->table('generated_documents')->value('verification_code');
    $this->browser(self::HOST_CHENNAI)->get("/api/v1/verify/{$code}")->assertJsonPath('data.status', 'cancelled');

    // A corrected one, with the next number; the register keeps both.
    expect($priya->get("/api/v1/students/{$ids['nila']}/transfer-certificates")->json('meta.may_ask'))->toBeTrue();
    $priya->post("/api/v1/students/{$ids['nila']}/transfer-certificates", [...TC_FORM, 'language' => 'ta'])->assertCreated();
    approveWaiting($principal);
    // In Tamil, with a Tamil font; the date of birth in words stays in English until Tamil words are checked (decision 71).
    expect($this->gotenberg->last())->toContain('மாற்றுச் சான்றிதழ்')->toContain('இதர பிற்படுத்தப்பட்ட வகுப்பு (OBC)')->toContain('Fourteenth March Two Thousand Fifteen');
    $second = $priya->get("/api/v1/students/{$ids['nila']}/transfer-certificates")->json('data.0.document_id');
    $fonts = PdfFonts::read((string) $priya->get("/api/v1/documents/{$second}/pdf")->getContent());
    expect($fonts)->toHaveKey('NotoSansTamil-Regular');
    $register = collect($priya->get('/api/v1/students/transfer-certificates')->json('data'));
    expect($register->map(fn ($r) => [$r['tc_no'], $r['status']])->all())->toBe([['TC/0002', 'issued'], ['TC/0001', 'cancelled']])
        ->and($register[1]['cancel_reason'])->toBe('Date of birth wrong');
});

it('issues nothing when the records change before the decision or the principal rejects; the vice principal only reads the register', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = tcSetup($this, $priya);
    $principal = principalForTc($this);

    // Moved to another section while it waits: the draft is out of date.
    $priya->post("/api/v1/students/{$ids['kavya']}/transfer-certificates", TC_FORM)->assertCreated();
    $enrollment = $priya->get("/api/v1/students/{$ids['kavya']}")->json('data.enrollments.0.id');
    $priya->post("/api/v1/students/enrollments/{$enrollment}/move", ['section' => $ids['6B'], 'effective_on' => '2026-12-01', 'reason' => 'Balancing sections'])->assertOk();
    $id = $principal->get('/api/v1/approvals?box=waiting')->json('data.0.id');
    $principal->post("/api/v1/approvals/{$id}/approve")->assertStatus(409);
    expect($priya->get("/api/v1/students/{$ids['kavya']}/transfer-certificates")->json('data.0.status'))->toBe('refused')
        ->and($priya->get("/api/v1/students/{$ids['kavya']}")->json('data.status'))->toBe('active');

    // Today is a last day like any other (in Indian time, whatever the server's clock says).
    $priya->post("/api/v1/students/{$ids['nila']}/transfer-certificates", [...TC_FORM, 'last_attended_on' => '2026-12-07', 'applied_on' => '2026-12-07'])->assertCreated();
    $id = $principal->get('/api/v1/approvals?box=waiting')->json('data.0.id');
    $principal->post("/api/v1/approvals/{$id}/reject", ['comment' => 'Fees are due'])->assertOk();
    expect($priya->get("/api/v1/students/{$ids['nila']}/transfer-certificates")->json('data.0.status'))->toBe('refused')
        ->and($priya->get('/api/v1/students/transfer-certificates')->json('data'))->toBe([])
        ->and(collect($priya->get('/api/v1/students/transfer-certificates?status=refused')->json('data'))->pluck('status')->all())->toBe(['refused', 'refused'])
        ->and(DB::connection('owner')->table('generated_documents')->count())->toBe(0);

    $vice = $this->makeUser('Lalitha Venkat', '9840033333');
    $this->grant($vice, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($vice, $this->chennai, ['vice_principal']);
    $lalitha = $this->signIn(self::HOST_CHENNAI, '9840033333');
    $lalitha->get('/api/v1/students/transfer-certificates')->assertOk();
    $lalitha->post("/api/v1/students/{$ids['nila']}/transfer-certificates", TC_FORM)->assertForbidden();
});
