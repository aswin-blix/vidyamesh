<?php

use App\Modules\Staff\Models\StaffDocument;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Browser;

/*
| Teacher compliance and documents (decision 101, Phase 2 M3 part B): qualifications, documents
| with expiry, police verification, Aadhaar's last four digits, PAN and bank account.
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
});

/** Uploads a PDF as a staff document, as the browser does, and answers its public ID. */
function staffUpload(Browser $browser, string $name = 'certificate.pdf'): string
{
    $client = Storage::disk('files')->getClient();
    $bucket = config('filesystems.disks.files.bucket');
    if (! $client->doesBucketExistV2($bucket)) {
        $client->createBucket(['Bucket' => $bucket]);
    }
    $bytes = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
    $start = $browser->post('/api/v1/files', ['category' => 'staff.document', 'name' => $name, 'size' => strlen($bytes), 'type' => 'application/pdf'])->assertCreated();
    Http::withHeaders($start->json('upload.headers'))->withBody($bytes, 'application/pdf')->put($start->json('upload.url'))->throw();
    $id = $start->json('data.id');
    $browser->post("/api/v1/files/{$id}/confirm")->assertOk();

    return $id;
}

function aTeacher(Browser $browser): string
{
    return $browser->post('/api/v1/staff', ['full_name' => 'S. Lakshmi', 'gender' => 'female', 'staff_type' => 'teaching', 'classification' => 'tgt', 'joined_on' => '2014-06-02'])->assertCreated()->json('data.id');
}

it('keeps qualifications with their certificates, adds up training hours by year, and keeps removed ones', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $id = aTeacher($priya);

    $priya->post("/api/v1/staff/{$id}/qualifications", ['kind' => 'degree', 'title' => 'M.Sc Mathematics', 'institution' => 'University of Madras', 'year' => 2010, 'file' => staffUpload($priya)])->assertCreated();
    $priya->post("/api/v1/staff/{$id}/qualifications", ['kind' => 'teaching_eligibility', 'title' => 'CTET Paper II', 'year' => 2013, 'hours' => 4])->assertCreated();
    $priya->post("/api/v1/staff/{$id}/qualifications", ['kind' => 'training', 'title' => 'CBSE capacity building: competency-based assessment', 'year' => 2026, 'hours' => '12.5'])->assertCreated();
    $records = $priya->post("/api/v1/staff/{$id}/qualifications", ['kind' => 'training', 'title' => 'First aid', 'year' => 2026, 'hours' => 6])->assertCreated()->json('data');
    $priya->post("/api/v1/staff/{$id}/qualifications", ['kind' => 'training', 'title' => 'POCSO awareness'])->assertStatus(422)->assertJsonValidationErrors('hours');

    expect($records['training_hours'])->toBe([2026 => '18.5'])
        ->and(collect($records['qualifications'])->firstWhere('title', 'CTET Paper II')['hours'])->toBeNull()
        ->and(collect($records['qualifications'])->firstWhere('title', 'M.Sc Mathematics')['file']['name'])->toBe('certificate.pdf');

    $degree = collect($records['qualifications'])->firstWhere('title', 'M.Sc Mathematics')['id'];
    $priya->post("/api/v1/staff/qualifications/{$degree}/verify")->assertOk();
    $first = collect($priya->post("/api/v1/staff/qualifications/{$degree}/remove", ['reason' => 'Uploaded the B.Sc certificate by mistake'])->assertOk()->json('data.qualifications'))->last();
    expect($first)->toMatchArray(['title' => 'M.Sc Mathematics', 'verified_by' => 'Priya Raghavan', 'removed_reason' => 'Uploaded the B.Sc certificate by mistake']);
    $priya->post("/api/v1/staff/qualifications/{$degree}/verify")->assertStatus(422);
});

it('keeps documents with their expiry, records police verification, and finds who still needs it', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $id = aTeacher($priya);
    $other = $priya->post('/api/v1/staff', ['full_name' => 'M. Raja', 'gender' => 'male', 'staff_type' => 'non_teaching', 'joined_on' => '2020-06-01'])->json('data.id');

    $soon = now('Asia/Kolkata')->addDays(20)->toDateString();
    $docs = $priya->post("/api/v1/staff/{$id}/documents", ['kind' => 'medical_fitness', 'number' => 'GH/CHN/7781', 'expires_on' => $soon, 'file' => staffUpload($priya)])->assertCreated()->json('data.documents');
    expect($docs[0])->toMatchArray(['kind' => 'medical_fitness', 'expires_on' => $soon, 'expiry' => 'expiring']);
    $priya->post("/api/v1/staff/{$id}/documents", ['kind' => 'other', 'file' => staffUpload($priya)])->assertStatus(422)->assertJsonValidationErrors('title');
    $priya->post("/api/v1/staff/{$id}/documents", ['kind' => 'aadhaar_card', 'file' => staffUpload($priya)])->assertStatus(422)->assertJsonValidationErrors('kind');

    // A police verification certificate records the date; the other member still needs it.
    $priya->post("/api/v1/staff/{$id}/documents", ['kind' => 'police_verification', 'number' => 'CHN/PV/2026/118', 'file' => staffUpload($priya)])->assertCreated();
    expect($priya->get("/api/v1/staff/{$id}")->json('data.police_verified_on'))->toBe(now('Asia/Kolkata')->toDateString())
        ->and(collect($priya->get('/api/v1/staff?compliance=police')->json('data'))->pluck('id')->all())->toBe([$other])
        ->and(collect($priya->get('/api/v1/staff?compliance=documents')->json('data'))->pluck('id')->all())->toBe([$id]);

    // Aadhaar keeps its last four digits only.
    $priya->put("/api/v1/staff/{$other}", ['full_name' => 'M. Raja', 'gender' => 'male', 'staff_type' => 'non_teaching', 'joined_on' => '2020-06-01', 'aadhaar_last4' => '12 34', 'police_verified_on' => '2026-08-14'])->assertOk()
        ->assertJsonPath('data.aadhaar_last4', '1234')->assertJsonPath('data.police_verified_on', '2026-08-14');

    $this->inSchool($this->chennai, function () {
        expect(fn () => DB::transaction(fn () => StaffDocument::query()->delete()))->toThrow(QueryException::class);
    });
});

it('keeps PAN and the bank account encrypted, changes them only with the password, and logs every look', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $id = aTeacher($priya);

    // The school admin sees the record but not PAN or the bank account.
    expect($priya->get("/api/v1/staff/{$id}")->json('data.financial'))->toBeNull();
    $priya->get("/api/v1/staff/{$id}/financial")->assertForbidden();

    $accountant = $this->makeUser('Karthik Subramanian', '9840012345');
    $this->grant($accountant, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($accountant, $this->chennai, ['accountant']);
    $karthik = $this->signIn(self::HOST_CHENNAI, '9840012345');
    $save = fn (array $data) => $karthik->put("/api/v1/staff/{$id}/financial", ['password' => self::PASSWORD, ...$data]);

    $karthik->put("/api/v1/staff/{$id}/financial", ['password' => 'wrong', 'pan' => 'ABCDE1234F'])->assertStatus(422)->assertJsonValidationErrors('password');
    $save(['pan' => 'abcde 1234 f', 'bank_account_no' => '3010 2233 4455', 'bank_ifsc' => 'sbin0001234'])->assertOk()
        ->assertJsonPath('data', ['pan' => 'XXXXXX234F', 'bank' => ['account' => 'XXXX4455', 'ifsc' => 'SBIN0001234', 'name' => null]]);
    $save(['pan' => 'ABC12', 'bank_ifsc' => 'SBI'])->assertStatus(422)->assertJsonValidationErrors(['pan', 'bank_ifsc']);
    // Leaving the account number out keeps it.
    $save(['pan' => 'ABCDE1234F', 'bank_ifsc' => 'SBIN0001234', 'bank_name' => 'State Bank of India, Mylapore'])->assertOk()->assertJsonPath('data.bank.account', 'XXXX4455');

    // Left out, the PAN stays too.
    $save(['bank_ifsc' => 'SBIN0001234'])->assertOk()->assertJsonPath('data.pan', 'XXXXXX234F');

    $raw = DB::connection('owner')->table('staff')->where('ulid', $id)->sole();
    expect($raw->pan)->not->toContain('ABCDE')->and($raw->bank_account_no)->not->toContain('30102233');
    $log = DB::connection('owner')->table('audit_logs')->where('event', 'staff.updated')->orderBy('id')->first();
    expect($log->new_values)->not->toContain('ABCDE')->toContain('[hidden]');

    $karthik->get("/api/v1/staff/{$id}/financial")->assertOk()->assertJsonPath('data', ['pan' => 'ABCDE1234F', 'bank_account_no' => '301022334455']);
    expect(DB::connection('owner')->table('audit_logs')->where('event', 'staff.financial_viewed')->pluck('user_id')->all())->toBe([$accountant->id]);

    // Another member of staff cannot have the same PAN.
    $other = aTeacher($priya);
    $karthik->put("/api/v1/staff/{$other}/financial", ['password' => self::PASSWORD, 'pan' => 'ABCDE1234F'])->assertStatus(422)->assertJsonValidationErrors('pan');
});
