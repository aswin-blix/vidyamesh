<?php

use App\Modules\Students\Models\StudentDocument;
use App\Modules\Students\Models\StudentMedical;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Browser;

/*
| A student's medical details and documents (decision 95, part D1), and pickup persons.
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin', 'principal']);
});

/** Chennai's 2026-27 with Class 6 A and Kavya in it. Returns her student public ID. */
function recordsSetup(Browser $browser): string
{
    $browser->post('/api/v1/structure/classes/presets', ['from' => '6', 'to' => '6'])->assertCreated();
    $six = $browser->get('/api/v1/structure/classes')->json('data.0.id');
    $year = $browser->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $browser->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $six, 'names' => ['A'], 'medium' => 'en'])->assertCreated();
    $section = $browser->get('/api/v1/students/choices')->json('data.years.0.sections.0.id');

    return $browser->post('/api/v1/students', [
        'section' => $section, 'admission_date' => '2026-06-01', 'full_name' => 'Kavya Murugan', 'date_of_birth' => '2015-03-14', 'gender' => 'female',
    ])->assertCreated()->json('data.id');
}

/** Uploads a file into a category, as the browser does, and answers its public ID. */
function uploadInto(Browser $browser, string $category, string $name, string $mime, string $bytes): string
{
    $client = Storage::disk('files')->getClient();
    $bucket = config('filesystems.disks.files.bucket');
    if (! $client->doesBucketExistV2($bucket)) {
        $client->createBucket(['Bucket' => $bucket]);
    }
    $start = $browser->post('/api/v1/files', ['category' => $category, 'name' => $name, 'size' => strlen($bytes), 'type' => $mime])->assertCreated();
    Http::withHeaders($start->json('upload.headers'))->withBody($bytes, $mime)->put($start->json('upload.url'))->throw();
    $id = $start->json('data.id');
    $browser->post("/api/v1/files/{$id}/confirm")->assertOk();

    return $id;
}

function aPicture(): string
{
    $image = imagecreatetruecolor(120, 160);
    imagefilledrectangle($image, 0, 0, 120, 160, imagecolorallocate($image, 120, 160, 200));
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

it('keeps medical details encrypted, shows them only to the nurse and the principal, and logs every look', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $kavya = recordsSetup($priya);

    $priya->get("/api/v1/students/{$kavya}/medical")->assertOk()->assertJsonPath('data.allergies', null);
    $priya->put("/api/v1/students/{$kavya}/medical", ['allergies' => 'Peanuts: carries an EpiPen', 'emergency_contact' => 'S. Lakshmi (mother), 98400 12345'])->assertOk()
        ->assertJsonPath('data.allergies', 'Peanuts: carries an EpiPen');
    $priya->put("/api/v1/students/{$kavya}/medical", ['allergies' => str_repeat('a', 1001)])->assertStatus(422)->assertJsonValidationErrors('allergies');

    // Encrypted in the database; the change is logged without its values.
    $raw = DB::connection('owner')->table('student_medical')->sole();
    expect($raw->allergies)->not->toContain('Peanuts');
    $log = DB::connection('owner')->table('audit_logs')->where('event', 'student_medical.created')->sole();
    expect($log->new_values)->not->toContain('Peanuts');

    // The nurse sees them too; each look is logged with who looked.
    $nurse = $this->makeUser('Sister Mary Joseph', '9840066666');
    $this->grant($nurse, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($nurse, $this->chennai, ['nurse']);
    $this->signIn(self::HOST_CHENNAI, '9840066666')->get("/api/v1/students/{$kavya}/medical")->assertOk()
        ->assertJsonPath('data.emergency_contact', 'S. Lakshmi (mother), 98400 12345');
    $views = DB::connection('owner')->table('audit_logs')->where('event', 'student_medical.viewed')->orderBy('id')->get();
    expect($views)->toHaveCount(2)->and($views->pluck('user_id')->all())->toBe([$this->priya->id, $nurse->id])
        ->and($views[1]->subject_label)->toBe('Kavya Murugan (0001)');

    // A school admin alone, and a support session, do not.
    $admin = $this->makeUser('Ganesh Iyer', '9840033333');
    $this->grant($admin, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($admin, $this->chennai, ['school_admin']);
    $this->signIn(self::HOST_CHENNAI, '9840033333')->get("/api/v1/students/{$kavya}/medical")->assertForbidden();

    $this->inSchool($this->chennai, function () {
        expect(fn () => DB::transaction(fn () => StudentMedical::query()->delete()))->toThrow(QueryException::class);
    });
});

it('adds a document with its file, verifies it, and keeps a removed one with its reason', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $kavya = recordsSetup($priya);
    $pdf = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
    $file = uploadInto($priya, 'students.document', 'birth-certificate.pdf', 'application/pdf', $pdf);

    $priya->post("/api/v1/students/{$kavya}/documents", ['kind' => 'other', 'file' => $file])
        ->assertStatus(422)->assertJsonValidationErrors(['title' => __('students.documents.title_needed')]);
    $priya->post("/api/v1/students/{$kavya}/documents", ['kind' => 'aadhaar_card', 'file' => $file])->assertStatus(422)->assertJsonValidationErrors('kind');
    $added = $priya->post("/api/v1/students/{$kavya}/documents", ['kind' => 'birth_certificate', 'number' => 'TN/CHN/2015/004512', 'file' => $file])->assertCreated();
    expect($added->json('data.0'))->toMatchArray(['kind' => 'birth_certificate', 'number' => 'TN/CHN/2015/004512', 'verified_on' => null])
        ->and($added->json('data.0.file.name'))->toBe('birth-certificate.pdf');
    // The same file cannot be used twice.
    $priya->post("/api/v1/students/{$kavya}/documents", ['kind' => 'transfer_certificate', 'file' => $file])
        ->assertStatus(422)->assertJsonValidationErrors(['file' => __('students.documents.file_invalid')]);

    $document = $added->json('data.0.id');
    $priya->post("/api/v1/students/documents/{$document}/verify")->assertOk()->assertJsonPath('data.0.verified_by', 'Priya Raghavan');
    $priya->post("/api/v1/students/documents/{$document}/remove", [])->assertStatus(422)->assertJsonValidationErrors('reason');
    $priya->post("/api/v1/students/documents/{$document}/remove", ['reason' => 'Uploaded the sister\'s certificate by mistake'])->assertOk()
        ->assertJsonPath('data.0.removed_reason', 'Uploaded the sister\'s certificate by mistake')->assertJsonPath('data.0.removed_by', 'Priya Raghavan');
    $priya->post("/api/v1/students/documents/{$document}/verify")->assertStatus(422)->assertJsonValidationErrors(['document' => __('students.documents.removed')]);

    $this->inSchool($this->chennai, function () {
        expect(fn () => DB::transaction(fn () => StudentDocument::query()->delete()))->toThrow(QueryException::class);
    });
    expect(DB::connection('owner')->table('audit_logs')->where('event', 'like', 'student_document.%')->count())->toBe(3);
});

it('keeps pickup persons with a photo and a last date, and removed ones as history', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $kavya = recordsSetup($priya);
    $photo = uploadInto($priya, 'guardians.pickup_photo', 'grandmother.png', 'image/png', aPicture());

    $priya->post("/api/v1/guardians/students/{$kavya}/pickup", ['name' => 'K. Pushpa', 'relation' => 'Grandmother', 'valid_until' => '2020-01-01'])
        ->assertStatus(422)->assertJsonValidationErrors(['valid_until' => __('guardians.pickup.past_date')]);
    $priya->post("/api/v1/guardians/students/{$kavya}/pickup", ['name' => 'K. Pushpa', 'relation' => 'Grandmother', 'mobile' => '12345'])->assertStatus(422)->assertJsonValidationErrors('mobile');
    $added = $priya->post("/api/v1/guardians/students/{$kavya}/pickup", ['name' => 'K. Pushpa', 'relation' => 'Grandmother', 'mobile' => '94440 12345', 'photo' => $photo])->assertCreated();
    expect($added->json('data.pickup.0'))->toMatchArray(['name' => 'K. Pushpa', 'relation' => 'Grandmother', 'mobile' => '+919444012345', 'current' => true])
        ->and($added->json('data.pickup.0.photo.id'))->toBe($photo);
    $priya->post("/api/v1/guardians/students/{$kavya}/pickup", ['name' => 'M. Selvam', 'relation' => 'School van driver', 'valid_until' => '2027-04-30'])->assertCreated();

    $grandmother = $added->json('data.pickup.0.id');
    $priya->put("/api/v1/guardians/pickup/{$grandmother}", ['name' => 'K. Pushpa', 'relation' => 'Grandmother (mother\'s mother)', 'photo' => $photo])->assertOk()
        ->assertJsonPath('data.pickup.0.relation', 'Grandmother (mother\'s mother)')->assertJsonPath('data.pickup.0.mobile', null);
    $removed = $priya->post("/api/v1/guardians/pickup/{$grandmother}/remove", ['reason' => 'Moved back to Madurai'])->assertOk();
    expect(array_map(fn ($p) => [$p['name'], $p['current'], $p['removed_reason']], $removed->json('data.pickup')))->toBe([
        ['M. Selvam', true, null], ['K. Pushpa', false, 'Moved back to Madurai'],
    ]);
    $priya->put("/api/v1/guardians/pickup/{$grandmother}", ['name' => 'K. Pushpa', 'relation' => 'Grandmother'])
        ->assertStatus(422)->assertJsonValidationErrors(['person' => __('guardians.pickup.removed')]);

    // Someone who sees guardians but does not change them.
    $accountant = $this->makeUser('Ganesh Iyer', '9840033333');
    $this->grant($accountant, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($accountant, $this->chennai, ['accountant']);
    $viewer = $this->signIn(self::HOST_CHENNAI, '9840033333');
    $viewer->get("/api/v1/guardians/students/{$kavya}")->assertOk()->assertJsonCount(2, 'data.pickup');
    $viewer->post("/api/v1/guardians/students/{$kavya}/pickup", ['name' => 'X', 'relation' => 'Y'])->assertForbidden();
});
