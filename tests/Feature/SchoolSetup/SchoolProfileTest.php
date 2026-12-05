<?php

use App\Platform\Documents\DataField;
use App\Platform\Documents\DocumentType;
use App\Platform\Documents\DocumentTypes;
use App\Platform\Documents\Rendering\Gotenberg;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Tenancy\Models\School;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Browser;
use Tests\Support\RecordingGotenberg;

/*
| The school's own profile and branding (decision 78).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
});

/** A small PNG picture. */
function brandingPng(int $width = 200, int $height = 80): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 36, 75, 155));
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

/** Uploads a picture for branding as the browser does. Returns the file's ID. */
function uploadBranding(Browser $browser, string $name): string
{
    $client = Storage::disk('files')->getClient();
    $bucket = config('filesystems.disks.files.bucket');
    if (! $client->doesBucketExistV2($bucket)) {
        $client->createBucket(['Bucket' => $bucket]);
    }

    $bytes = brandingPng();
    $start = $browser->post('/api/v1/files', ['category' => 'school.branding', 'name' => $name, 'size' => strlen($bytes), 'type' => 'image/png'])->assertCreated();
    Http::withHeaders($start->json('upload.headers'))->withBody($bytes, 'image/png')->put($start->json('upload.url'))->throw();
    $id = $start->json('data.id');
    $browser->post("/api/v1/files/{$id}/confirm")->assertOk();

    return $id;
}

it('shows the school its profile, with the boards and states to choose from', function () {
    $profile = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')->get('/api/v1/school/profile')->assertOk();

    expect($profile->json('data'))->toMatchArray(['id' => $this->chennai->ulid, 'name' => 'Sri Vidya Matriculation School, Chennai', 'slug' => 'sri-vidya-chennai', 'board' => null, 'state' => null])
        ->and($profile->json('data.branding'))->toBe(['accent' => null, 'logo' => null, 'letterhead' => null, 'signature' => null, 'stamp' => null])
        ->and($profile->json('meta.boards'))->toBe(['cbse', 'icse', 'state', 'ib', 'cambridge', 'other'])
        ->and($profile->json('meta.states'))->toHaveCount(36)
        ->and(collect($profile->json('meta.states'))->firstWhere('code', '33'))->toBe(['code' => '33', 'name' => 'Tamil Nadu']);
});

it('saves the profile, logs only what changed, and never the web address', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $priya->put('/api/v1/school/profile', [
        'name' => 'Sri Vidya Matriculation Higher Secondary School',
        'name_local' => 'ஸ்ரீ வித்யா மெட்ரிகுலேஷன் மேல்நிலைப் பள்ளி',
        'board' => 'state',
        'medium' => 'English',
        'udise_code' => '33020400512',
        'address' => '14, Bazaar Street, T. Nagar',
        'city' => 'Chennai',
        'state' => '33',
        'pin_code' => '600017',
        'phone' => '044 2434 5678',
        'email' => 'office@srividya.example',
        'slug' => 'somewhere-else',
    ])->assertOk()
        ->assertJsonPath('data.state', ['code' => '33', 'name' => 'Tamil Nadu'])
        ->assertJsonPath('data.board', 'state')
        ->assertJsonPath('data.slug', 'sri-vidya-chennai');

    $audit = DB::connection('owner')->table('audit_logs')->where('event', 'school.profile_updated')->sole();
    expect(json_decode($audit->new_values, true))->toMatchArray(['name' => 'Sri Vidya Matriculation Higher Secondary School', 'board' => 'state', 'state' => 'Tamil Nadu', 'pin_code' => '600017'])
        ->and(json_decode($audit->old_values, true))->toMatchArray(['name' => 'Sri Vidya Matriculation School, Chennai', 'state' => null])
        ->and(json_decode($audit->new_values, true))->not->toHaveKey('affiliation_no')
        ->and($audit->school_id)->toBe($this->chennai->id);

    // Saving the same again logs nothing.
    $priya->put('/api/v1/school/profile', ['state' => '33'] + $priya->get('/api/v1/school/profile')->json('data'))->assertOk();
    expect(DB::connection('owner')->table('audit_logs')->where('event', 'school.profile_updated')->count())->toBe(1);
});

it('checks the UDISE+ code, PIN code, phone, email and state', function () {
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')
        ->put('/api/v1/school/profile', ['name' => '', 'udise_code' => '3302', 'pin_code' => '060017', 'phone' => 'call us', 'email' => 'office', 'state' => '99', 'board' => 'matric'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['name', 'udise_code', 'pin_code', 'phone', 'email', 'state', 'board']);
});

it('lets the Vice Principal see the profile but not change it, and keeps it from class teachers', function () {
    $vice = $this->makeUser('Lalitha Venkat', '9840033333');
    $this->grant($vice, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($vice, $this->chennai, ['vice_principal']);
    $browser = $this->signIn(self::HOST_CHENNAI, '9840033333');
    $browser->get('/api/v1/school/profile')->assertOk();
    $browser->put('/api/v1/school/profile', ['name' => 'Another name'])->assertForbidden();
    $browser->put('/api/v1/school/branding', ['accent' => '#244b9b'])->assertForbidden();

    $teacher = $this->makeUser('Divya Krishnan', '9840011111');
    $this->grant($teacher, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($teacher, $this->chennai, ['class_teacher']);
    $this->signIn(self::HOST_CHENNAI, '9840011111')->get('/api/v1/school/profile')->assertForbidden();
});

it('sets the logo and other pictures from uploads, shows the logo on the sign-in page, and refuses a pale colour', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $logo = uploadBranding($priya, 'logo.png');
    $stamp = uploadBranding($priya, 'stamp.png');

    $priya->put('/api/v1/school/branding', ['accent' => '#FFD54F', 'logo' => $logo])
        ->assertStatus(422)->assertJsonValidationErrors(['accent' => __('school_setup.accent_too_light')]);

    $saved = $priya->put('/api/v1/school/branding', ['accent' => '#1B5E20', 'logo' => $logo, 'stamp' => $stamp])->assertOk();
    expect($saved->json('data.branding.accent'))->toBe('#1b5e20')
        ->and($saved->json('data.branding.logo'))->toMatchArray(['id' => $logo, 'name' => 'logo.png'])
        ->and($saved->json('data.branding.logo.url'))->toBeString()
        ->and($saved->json('data.branding.letterhead'))->toBeNull();

    // The pictures now belong to the school.
    $file = DB::connection('owner')->table('files')->where('ulid', $logo)->first();
    expect($file->owner_type)->toBe((new School)->getMorphClass())->and($file->owner_id)->toBe($this->chennai->id);

    // Anyone at the school's address sees the logo and colour, before signing in.
    $workspace = $this->browser(self::HOST_CHENNAI)->get('/api/v1/workspace')->assertOk();
    expect($workspace->json('data.school.branding.accent'))->toBe('#1b5e20')
        ->and($workspace->json('data.school.branding.logo_url'))->toBeString()
        ->and($workspace->json('data.school.branding'))->not->toHaveKey('stamp');

    $audit = DB::connection('owner')->table('audit_logs')->where('event', 'school.branding_updated')->sole();
    expect(json_decode($audit->new_values, true))->toEqual(['accent' => '#1b5e20', 'logo' => $logo, 'stamp' => $stamp]);

    // Removing the stamp keeps the rest.
    $priya->put('/api/v1/school/branding', ['accent' => '#1b5e20', 'logo' => $logo])->assertOk()->assertJsonPath('data.branding.stamp', null);
});

it('refuses a picture someone else uploaded, or one uploaded for something else', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $logo = uploadBranding($priya, 'logo.png');

    $principal = $this->makeUser('Sundaram Pillai', '9840044444');
    $this->grant($principal, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($principal, $this->chennai, ['principal']);
    $this->signIn(self::HOST_CHENNAI, '9840044444')
        ->put('/api/v1/school/branding', ['logo' => $logo])
        ->assertStatus(422)->assertJsonValidationErrors(['logo' => __('school_setup.picture_invalid')]);
});

it('lets the application change only a school\'s profile, never its address or status', function () {
    $update = fn (array $values) => $this->inSchool($this->chennai, fn () => School::query()->whereKey($this->chennai->id)->update($values));

    expect($update(['city' => 'Chennai']))->toBe(1);
    expect(fn () => $update(['slug' => 'elsewhere']))->toThrow(QueryException::class);
    expect(fn () => $update(['status' => 'closed']))->toThrow(QueryException::class);
});

it('gives every document the school\'s board, city, state and pictures', function () {
    $recorder = new RecordingGotenberg;
    app()->instance(Gotenberg::class, $recorder);
    DocumentTypes::define(new DocumentType('test.certificate', 'Fee certificate', [new DataField('student.name', 'Student name', 'Kavya Murugan')],
        base_path('tests/Support/documents/test-certificate'), 'documents.template.view', 'documents.template.edit'));

    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $logo = uploadBranding($priya, 'logo.png');
    $priya->put('/api/v1/school/profile', ['name' => 'Sri Vidya Matriculation School, Chennai', 'board' => 'cbse', 'city' => 'Chennai', 'state' => '33'])->assertOk();
    $priya->put('/api/v1/school/branding', ['logo' => $logo])->assertOk();

    $priya->post('/api/v1/document-templates/test.certificate/en/preview', [
        'html' => '<p>{{ school.board }} · {{ school.city }}, {{ school.state }}</p>{{ school.logo|image(60) }}{{ school.stamp|image }}',
        'paper' => ['size' => 'A4', 'orientation' => 'portrait', 'margin_mm' => 15],
    ])->assertOk();

    // The stamp was never set, so it draws nothing.
    expect($recorder->last())->toStartWith('<p>CBSE · Chennai, Tamil Nadu</p><img src="data:image/png;base64,')
        ->and($recorder->last())->toEndWith('" width="60" alt="">');

    // A board outside the list is not printed.
    $priya->put('/api/v1/school/profile', ['name' => 'Sri Vidya Matriculation School, Chennai', 'board' => 'other'])->assertOk();
    $priya->post('/api/v1/document-templates/test.certificate/en/preview', ['html' => '<p>{{ school.board }}</p>', 'paper' => ['size' => 'A4', 'orientation' => 'portrait', 'margin_mm' => 15]])->assertOk();
    expect($recorder->last())->toBe('<p></p>');
});
