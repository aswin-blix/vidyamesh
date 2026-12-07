<?php

use App\Modules\Guardians\Contracts\StudentGuardians;
use App\Modules\Students\Models\Student;
use App\Platform\Documents\Documents;
use App\Platform\Documents\Rendering\Gotenberg;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Support\Facades\DB;
use Tests\Support\Browser;
use Tests\Support\PdfFonts;
use Tests\Support\RecordingGotenberg;
use Tests\TestCase;

/*
| The Admission and Withdrawal Register and the TC register on paper (decision 109, Phase 2 M5
| part D): printouts from the school's templates for a period, in English, Tamil or Hindi, never
| numbered or kept, each printing audited. Prints through the real PDF service (docker compose).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $this->travelTo(now()->setDate(2026, 12, 7)->setTime(10, 0));
    $this->gotenberg = new RecordingGotenberg;
    app()->instance(Gotenberg::class, $this->gotenberg);
});

/**
 * Chennai's 2026-27 with Class 6 A and B, and three students with fathers: Kavya and Nila
 * admitted on 1 June, Arjun on 15 July. Returns their public IDs and the sections'.
 *
 * @return array<string, string>
 */
function registersSetup(TestCase $t, Browser $browser): array
{
    $browser->post('/api/v1/structure/classes/presets', ['from' => '6', 'to' => '6'])->assertCreated();
    $six = $browser->get('/api/v1/structure/classes')->json('data.0.id');
    $year = $browser->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $browser->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $six, 'names' => ['A', 'B'], 'medium' => 'en'])->assertCreated();
    $sections = collect($browser->get('/api/v1/students/choices')->json('data.years.0.sections'))->pluck('id', 'label');
    $admit = fn (string $name, string $father, string $on, array $more = []) => tap($browser->post('/api/v1/students', ['section' => $sections['Class 6 A'], 'admission_date' => $on, 'full_name' => $name,
        'date_of_birth' => '2015-03-14', 'gender' => 'female', 'religion' => 'hindu', 'category' => 'obc', ...$more])->assertCreated()->json('data.id'),
        fn (string $id) => (fn () => $this->inSchool($this->chennai, fn () => app(StudentGuardians::class)
            ->link(Student::query()->where('ulid', $id)->firstOrFail(), ['full_name' => $father, 'mobile' => null, 'occupation' => 'Electrician'], 'father')))->call($t));

    return [
        'kavya' => $admit('Kavya M', 'R. Murugan', '2026-06-01', ['address' => ['line' => '12, Gandhi Street, T. Nagar', 'city' => 'Chennai', 'pin_code' => '600017'],
            'previous_school' => ['name' => 'Little Flower Nursery', 'tc_no' => '118', 'left_on' => '2026-04-30']]),
        'nila' => $admit('Nila R', 'K. Ramesh', '2026-06-01'),
        'arjun' => $admit('Arjun S', 'P. Selvam', '2026-07-15', ['gender' => 'male']),
        '6B' => $sections['Class 6 B'],
    ];
}

function registersPrincipal(TestCase $t): Browser
{
    return (function () {
        $principal = $this->makeUser('Meenakshi Sundaram', '9840044444');
        $this->grant($principal, MemberType::Staff, school: $this->chennai);
        $this->giveRoles($principal, $this->chennai, ['principal']);

        return $this->signIn(self::HOST_CHENNAI, '9840044444');
    })->call($t);
}

/** Approves the one request waiting for the principal. */
function registersApprove(Browser $principal): void
{
    $waiting = $principal->get('/api/v1/approvals?box=waiting')->json('data');
    expect($waiting)->toHaveCount(1);
    $principal->post("/api/v1/approvals/{$waiting[0]['id']}/approve")->assertOk();
}

const REGISTERS_TC = ['language' => 'en', 'last_attended_on' => '2026-11-28', 'applied_on' => '2026-12-01', 'reason' => 'Family moving to Bengaluru',
    'going_to' => 'Kendriya Vidyalaya, Hebbal', 'conduct' => 'Good', 'promotion' => 'yes'];

it('prints the Admission and Withdrawal Register for a period: each admission by number, its leaving and coming back, its TC, and later changes as dated amendments', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = registersSetup($this, $priya);
    $principal = registersPrincipal($this);

    // Kavya leaves with a TC; Nila is withdrawn and comes back into 6 B.
    $priya->post("/api/v1/students/{$ids['kavya']}/transfer-certificates", REGISTERS_TC)->assertCreated();
    registersApprove($principal);
    $priya->post("/api/v1/students/{$ids['nila']}/leave", ['status' => 'withdrawn', 'effective_on' => '2026-08-10', 'reason' => 'Family moved to Coimbatore'])->assertOk();
    $priya->post("/api/v1/students/{$ids['nila']}/readmit", ['section' => $ids['6B'], 'effective_on' => '2026-09-01', 'reason' => 'Came back to Chennai'])->assertOk();

    // Arjun's name is corrected through the Principal, and his admission date changed in the office.
    $profile = $priya->get("/api/v1/students/{$ids['arjun']}")->json('data');
    $priya->put("/api/v1/students/{$ids['arjun']}", [...$profile, 'section' => null, 'full_name' => 'Arjun Selvam', 'correction_reason' => 'As in the birth certificate'])->assertOk();
    registersApprove($principal);
    $this->travelTo(now()->setDate(2026, 12, 7)->setTime(11, 0));
    $priya->put("/api/v1/students/{$ids['arjun']}", [...$priya->get("/api/v1/students/{$ids['arjun']}")->json('data'), 'section' => null, 'admission_date' => '2026-07-16'])->assertOk();

    $this->gotenberg->bodies = [];
    $pdf = $priya->get('/api/v1/students/registers/admissions?from=2026-06-01&to=2027-04-30&language=en')->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', 'attachment; filename="admission-register-2026-06-01-to-2027-04-30.pdf"');
    expect(substr((string) $pdf->getContent(), 0, 5))->toBe('%PDF-');
    $page = $this->gotenberg->last();

    // By admission number, with the details of the admission.
    expect($page)->toContain('ADMISSION AND WITHDRAWAL REGISTER')->toContain('Students admitted from 01/06/2026 to 30/04/2027 · 3 entries · Printed on 07/12/2026')
        ->and(strpos($page, 'Kavya M'))->toBeLessThan(strpos($page, 'Nila R'))
        ->and(strpos($page, 'Nila R'))->toBeLessThan(strpos($page, 'Arjun Selvam'));
    foreach (['R. Murugan', 'Electrician', '12, Gandhi Street, T. Nagar, Chennai – 600017', 'Fourteenth March Two Thousand Fifteen', 'Indian, Hindu', 'Little Flower Nursery', 'TC 118, 30/04/2026'] as $text) {
        expect($page)->toContain($text);
    }
    // Kavya's leaving with her TC; Nila studying again, with her leaving and return in the remarks.
    expect($page)->toContain('28/11/2026<span class="small">Class 6</span><span class="small">Transferred with a TC</span>')
        ->toContain('Family moving to Bengaluru')->toContain('TC/0001<span class="small">07/12/2026</span>')
        ->toContain('10/08/2026: Withdrawn (Class 6). Family moved to Coimbatore')
        ->toContain('01/09/2026: Re-admitted (Class 6). Came back to Chennai');
    // Arjun's changes as dated amendments, with the reason the correction gave.
    expect($page)->toContain('07/12/2026: Name amended from “Arjun S” to “Arjun Selvam”. As in the birth certificate')
        ->toContain('07/12/2026: Date of admission amended from “15/07/2026” to “16/07/2026”');

    // A shorter period leaves out those admitted later; none at all says so.
    $priya->get('/api/v1/students/registers/admissions?from=2026-06-01&to=2026-06-30&language=en')->assertOk();
    expect($this->gotenberg->last())->toContain('· 2 entries ·')->not->toContain('Arjun');
    $priya->get('/api/v1/students/registers/admissions?from=2026-07-01&to=2026-07-31&language=en')->assertOk();
    expect($this->gotenberg->last())->toContain('· 1 entry ·')->toContain('Arjun Selvam')->not->toContain('Kavya');
    $priya->get('/api/v1/students/registers/admissions?from=2025-06-01&to=2025-06-30&language=en')->assertOk();
    expect($this->gotenberg->last())->toContain('No student was admitted in this period.');

    // Each printing is audited with what it covered; nothing is issued or kept.
    $log = DB::connection('owner')->table('audit_logs')->where('event', 'document.printed')->orderBy('id')->first();
    expect(json_decode((string) $log->new_values, true))->toEqual(['type' => 'students.admission_register', 'language' => 'en', 'rows' => 3, 'filter' => '{"from":"2026-06-01","to":"2027-04-30"}'])
        ->and($log->subject_label)->toBe('Admission and Withdrawal Register')
        ->and(DB::connection('owner')->table('generated_documents')->where('type_key', 'like', 'students.%register')->count())->toBe(0);
});

it('prints the TC register by number with cancelled TCs and why, in Hindi with a Devanagari font', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = registersSetup($this, $priya);
    $principal = registersPrincipal($this);
    $priya->post("/api/v1/students/{$ids['kavya']}/transfer-certificates", REGISTERS_TC)->assertCreated();
    registersApprove($principal);
    $first = $priya->get("/api/v1/students/{$ids['kavya']}/transfer-certificates")->json('data.0.id');
    $priya->post("/api/v1/students/transfer-certificates/{$first}/cancel", ['reason' => 'Date of birth wrong'])->assertOk();
    registersApprove($principal);
    $priya->post("/api/v1/students/{$ids['nila']}/transfer-certificates", [...REGISTERS_TC, 'reason' => 'Parents transferred to Madurai'])->assertCreated();
    registersApprove($principal);

    $priya->get('/api/v1/students/registers/transfer-certificates?from=2026-06-01&to=2027-04-30&language=en')->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="tc-register-2026-06-01-to-2027-04-30.pdf"');
    $page = $this->gotenberg->last();
    expect($page)->toContain('REGISTER OF TRANSFER CERTIFICATES')->toContain('2 certificates')
        ->toContain('<tr class="cancelled">')->toContain('Cancelled<span class="small">07/12/2026: Date of birth wrong</span>')
        ->toContain('Parents transferred to Madurai')->toContain('R. Murugan')->toContain('Class 6 A')
        ->and(strpos($page, 'TC/0001'))->toBeLessThan(strpos($page, 'TC/0002'));

    $pdf = (string) $priya->get('/api/v1/students/registers/transfer-certificates?from=2026-06-01&to=2027-04-30&language=hi')->assertOk()->getContent();
    expect($this->gotenberg->last())->toContain('स्थानांतरण प्रमाण-पत्र रजिस्टर')->toContain('रद्द')->toContain('जारी');
    $fonts = PdfFonts::read($pdf);
    expect($fonts)->toHaveKey('NotoSansDevanagari-Regular')
        ->and(mb_str_split('स्थानंतरणमापजी'))->each(fn ($letter) => $letter->toBeIn(mb_str_split($fonts['NotoSansDevanagari-Regular'].($fonts['NotoSansDevanagari-Bold'] ?? ''))));

    // Before the first TC was issued, none.
    $priya->get('/api/v1/students/registers/transfer-certificates?from=2026-06-01&to=2026-12-06&language=ta')->assertOk();
    expect($this->gotenberg->last())->toContain('மாற்றுச் சான்றிதழ் பதிவேடு')->toContain('இக்காலத்தில் எந்த மாற்றுச் சான்றிதழும் வழங்கப்படவில்லை.');
});

it('prints only for those who may, for a period and language it understands, and up to the most lines one printing takes', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    registersSetup($this, $priya);

    $priya->get('/api/v1/students/registers/admissions?from=2026-07-01&to=2026-06-01&language=en')->assertStatus(422)->assertJsonValidationErrors('to');
    $priya->get('/api/v1/students/registers/admissions?from=2026-06-01&to=2026-07-01&language=fr')->assertStatus(422)->assertJsonValidationErrors('language');
    config(['documents.printout_max_rows' => 2]);
    $priya->get('/api/v1/students/registers/admissions?from=2026-06-01&to=2027-04-30&language=en')->assertStatus(422)
        ->assertJsonPath('errors.to.0', 'That would print 3 rows; one printing takes up to 2. Print a shorter period at a time.');
    $priya->get('/api/v1/students/registers/admissions?from=2026-06-01&to=2026-06-30&language=en')->assertOk();

    // A class teacher has no register to print.
    $teacher = $this->makeUser('Divya Krishnan', '9840055555');
    $this->grant($teacher, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($teacher, $this->chennai, ['class_teacher']);
    $this->signIn(self::HOST_CHENNAI, '9840055555')->get('/api/v1/students/registers/admissions?from=2026-06-01&to=2026-06-30&language=en')->assertForbidden();

    // The registers are among the school's document layouts, and their defaults draw with the samples.
    $types = collect($priya->get('/api/v1/document-templates')->json('data'))->pluck('name', 'key');
    expect($types['students.admission_register'])->toBe('Admission and Withdrawal Register')->and($types['students.tc_register'])->toBe('TC register');
    foreach (['students.admission_register', 'students.tc_register'] as $key) {
        foreach (['en', 'ta', 'hi'] as $language) {
            $template = $priya->get("/api/v1/document-templates/{$key}/{$language}")->assertOk()->json('data');
            expect(collect($template['fields'])->where('path', 'document.date'))->toHaveCount(1)
                ->and(collect($template['fields'])->where('path', 'document.number'))->toHaveCount(0);
            $priya->post("/api/v1/document-templates/{$key}/{$language}/preview", ['html' => $template['html'], 'css' => $template['css'], 'paper' => $template['paper']])->assertOk();
        }
    }

    // A printout is never issued.
    $this->inSchool($this->chennai, fn () => expect(fn () => app(Documents::class)->generate('students.tc_register', Student::query()->firstOrFail(), [], 'X/1', 'x'))
        ->toThrow(LogicException::class));
});
