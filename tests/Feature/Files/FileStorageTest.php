<?php

use App\Platform\Access\Models\Role;
use App\Platform\Audit\Models\AuditLog;
use App\Platform\Files\FileCategories;
use App\Platform\Files\FileCategory;
use App\Platform\Files\FileStorage;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Files\Scanning\ClamAvScanner;
use App\Platform\Files\Scanning\ScannerUnavailable;
use App\Platform\Files\Scanning\ScanResult;
use App\Platform\Files\Scanning\VirusScanner;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Browser;

const EICAR = 'X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);

    FileCategories::define(new FileCategory('test_photo', ['image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png']], 1_048_576, thumbnails: true));
    FileCategories::define(new FileCategory('test_document', ['application/pdf' => ['pdf'], 'text/plain' => ['txt']], 2_097_152, uploadPermission: 'audit.log.view'));

    $client = Storage::disk('files')->getClient();
    $bucket = config('filesystems.disks.files.bucket');
    if (! $client->doesBucketExistV2($bucket)) {
        $client->createBucket(['Bucket' => $bucket]);
    }
    Storage::disk('files')->deleteDirectory('org');
});

function jpeg(int $width = 800, int $height = 600, string $exif = ''): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 22, 163, 106));
    ob_start();
    imagejpeg($image, null, 85);
    $bytes = (string) ob_get_clean();

    if ($exif === '') {
        return $bytes;
    }

    // An APP1 segment straight after the start-of-image marker, as a phone camera writes it.
    $payload = "Exif\0\0".$exif;

    return substr($bytes, 0, 2)."\xFF\xE1".pack('n', strlen($payload) + 2).$payload.substr($bytes, 2);
}

function pdf(): string
{
    return "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
}

/** Ask for an upload, then send the bytes straight to the bucket as the browser does. Returns the file's ID. */
function sendFile(Browser $browser, string $category, string $name, string $bytes, string $type, ?int $declaredSize = null): string
{
    $start = $browser->post('/api/v1/files', ['category' => $category, 'name' => $name, 'size' => $declaredSize ?? strlen($bytes), 'type' => $type])
        ->assertCreated();

    Http::withHeaders($start->json('upload.headers'))->withBody($bytes, $type)->put($start->json('upload.url'))->throw();

    return $start->json('data.id');
}

function fakeScanner(Closure $scan): void
{
    app()->instance(VirusScanner::class, new class($scan) implements VirusScanner
    {
        public function __construct(private Closure $scan) {}

        public function scan($stream): ScanResult
        {
            return ($this->scan)(stream_get_contents($stream));
        }
    });
}

it('takes a photo straight from the browser to the bucket, under the school\'s own path', function () {
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $photo = jpeg();

    $id = sendFile($browser, 'test_photo', 'Kavya Murugan.jpg', $photo, 'image/jpeg');
    $browser->post("/api/v1/files/{$id}/confirm")
        ->assertOk()
        ->assertJsonPath('data.type', 'image/jpeg')
        ->assertJsonPath('data.size', strlen($photo))
        ->assertJsonPath('data.scan_status', 'clean')
        ->assertJsonPath('data.has_thumbnail', true);

    $file = DB::connection('owner')->table('files')->where('ulid', $id)->sole();
    expect($file->path)->toStartWith("org/{$this->trustA->ulid}/school/{$this->chennai->ulid}/test_photo/")
        ->and($file->checksum)->toBe(hash('sha256', $photo))
        ->and($file->school_id)->toBe($this->chennai->id);

    // The signed download link gives back the same bytes, for a few minutes.
    $download = $browser->get("/api/v1/files/{$id}/download")->assertOk();
    $response = Http::get($download->json('data.url'));
    expect($response->body())->toBe($photo)
        ->and($response->header('Content-Disposition'))->toContain('inline')
        ->and($download->json('data.expires_at'))->toBe(now()->utc()->addMinutes(5)->toIso8601String());
});

it('makes a small thumbnail without the camera\'s location data', function () {
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $id = sendFile($browser, 'test_photo', 'photo.jpg', jpeg(1200, 900, 'GPSLatitude 13.0827 N GPSLongitude 80.2707 E'), 'image/jpeg');
    $browser->post("/api/v1/files/{$id}/confirm")->assertOk();

    $url = $browser->get("/api/v1/files/{$id}/download?variant=thumbnail")->assertOk()->json('data.url');
    $thumbnail = Http::get($url)->body();
    $size = getimagesizefromstring($thumbnail);

    expect($size['mime'])->toBe('image/webp')
        ->and(max($size[0], $size[1]))->toBe(FileStorage::THUMBNAIL_PIXELS)
        ->and($thumbnail)->not->toContain('GPSLatitude');
});

it('judges a file by its bytes, not by its name or what the browser claims', function () {
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    // A web page renamed to look like a photo.
    $id = sendFile($browser, 'test_photo', 'photo.jpg', '<html><script>alert(1)</script></html>', 'image/jpeg');
    $browser->post("/api/v1/files/{$id}/confirm")->assertStatus(422)->assertJsonValidationErrors(['file' => __('files.wrong_type')]);

    $path = DB::connection('owner')->table('files')->where('ulid', $id)->value('path');
    expect($path)->toBeNull(); // the row is gone, and so are the bytes:
    expect(Storage::disk('files')->allFiles('org'))->toBe([]);

    // A real JPEG with a name that does not match its type.
    $id = sendFile($browser, 'test_photo', 'photo.png', jpeg(), 'image/png');
    $browser->post("/api/v1/files/{$id}/confirm")->assertStatus(422);
});

it('refuses a file larger than its category allows, even when the browser declared it smaller', function () {
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $browser->post('/api/v1/files', ['category' => 'test_photo', 'name' => 'big.jpg', 'size' => 5_000_000, 'type' => 'image/jpeg'])
        ->assertStatus(422)->assertJsonValidationErrors('size');

    // Declared 1 KB; sends 1.5 MB. S3 itself refuses this; a store that does not is caught here.
    $big = jpeg().str_repeat("\0", 1_572_864);
    try {
        $id = sendFile($browser, 'test_photo', 'big.jpg', $big, 'image/jpeg', declaredSize: 1024);
    } catch (RequestException) {
        $this->markTestSkipped('This store enforces the signed length itself.');
    }
    $browser->post("/api/v1/files/{$id}/confirm")
        ->assertStatus(422)->assertJsonValidationErrors(['file' => __('files.too_large', ['size' => '1 MB'])]);
    expect(Storage::disk('files')->allFiles('org'))->toBe([]);
});

it('checks the request before signing anything', function () {
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $browser->post('/api/v1/files', ['category' => 'no_such_category', 'name' => 'a.jpg', 'size' => 10, 'type' => 'image/jpeg'])
        ->assertStatus(422)->assertJsonValidationErrors('category');
    $browser->post('/api/v1/files', ['category' => 'test_photo', 'name' => 'report.pdf', 'size' => 10, 'type' => 'application/pdf'])
        ->assertStatus(422)->assertJsonValidationErrors('type');

    $id = $browser->post('/api/v1/files', ['category' => 'test_photo', 'name' => 'a.jpg', 'size' => 10, 'type' => 'image/jpeg'])->json('data.id');
    $browser->post("/api/v1/files/{$id}/confirm")->assertStatus(422)->assertJsonValidationErrors(['file' => __('files.not_uploaded')]);
});

it('lets only people with the category\'s permission upload to it', function () {
    $divya = $this->makeUser('Divya Krishnan', '9840011111');
    $this->grant($divya, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($divya, $this->chennai, ['class_teacher']);

    $this->signIn(self::HOST_CHENNAI, '9840011111')
        ->post('/api/v1/files', ['category' => 'test_document', 'name' => 'a.pdf', 'size' => 10, 'type' => 'application/pdf'])
        ->assertForbidden();

    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')
        ->post('/api/v1/files', ['category' => 'test_document', 'name' => 'a.pdf', 'size' => 10, 'type' => 'application/pdf'])
        ->assertCreated();
});

it('shows a file only to its uploader until it is scanned clean, then to whoever may see its record', function () {
    $divya = $this->makeUser('Divya Krishnan', '9840011111');
    $this->grant($divya, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($divya, $this->chennai, ['vice_principal']); // can view roles
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $other = $this->signIn(self::HOST_CHENNAI, '9840011111');

    fakeScanner(fn () => throw new ScannerUnavailable('clamd is restarting'));
    $id = sendFile($priya, 'test_document', 'minutes.pdf', pdf(), 'application/pdf');
    $priya->post("/api/v1/files/{$id}/confirm")->assertOk()->assertJsonPath('data.scan_status', 'pending');

    // Belongs to a record Divya may see, but is not scanned yet.
    $file = $this->inSchool($this->chennai, function () use ($id) {
        $file = StoredFile::query()->where('ulid', $id)->sole();

        return app(FileStorage::class)->attach($file, Role::query()->where('template_key', 'principal')->sole());
    });
    $priya->get("/api/v1/files/{$id}/download")->assertOk();
    $other->get("/api/v1/files/{$id}/download")->assertNotFound();
    $other->post("/api/v1/files/{$id}/confirm")->assertNotFound();

    fakeScanner(fn () => ScanResult::clean());
    $this->inSchool($this->chennai, fn () => app(FileStorage::class)->scan($file->fresh()));
    $other->get("/api/v1/files/{$id}/download")->assertOk()->assertJsonStructure(['data' => ['url', 'expires_at']]);
    $other->get("/api/v1/files/{$id}")->assertOk()->assertJsonPath('data.name', 'minutes.pdf');

    // Without the right to see the record, there is no file.
    $karthik = $this->makeUser('Karthik Subramanian', '9840012345');
    $this->grant($karthik, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($karthik, $this->chennai, ['class_teacher']);
    $this->signIn(self::HOST_CHENNAI, '9840012345')->get("/api/v1/files/{$id}/download")->assertNotFound();
});

it('removes an infected file, keeps the record of it, and writes it to the audit log', function () {
    fakeScanner(fn (string $bytes) => str_contains($bytes, 'EICAR') ? ScanResult::infected('Eicar-Signature') : ScanResult::clean());
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $id = sendFile($browser, 'test_document', 'notes.txt', EICAR, 'text/plain');
    $browser->post("/api/v1/files/{$id}/confirm")->assertOk()->assertJsonPath('data.scan_status', 'infected');

    expect(Storage::disk('files')->allFiles('org'))->toBe([]);
    $browser->get("/api/v1/files/{$id}/download")->assertNotFound();
    expect(AuditLog::on('owner')->where('event', 'file.infected')->sole()->new_values)->toBe(['signature' => 'Eicar-Signature']);
});

it('never shows one school\'s file to another', function () {
    $this->giveRoles($this->arun, $this->coimbatore, ['principal']);
    $id = sendFile($this->signIn(self::HOST_CHENNAI, 'priya@srividya.example'), 'test_photo', 'p.jpg', jpeg(), 'image/jpeg');
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')->post("/api/v1/files/{$id}/confirm")->assertOk();

    $coimbatore = $this->signIn(self::HOST_COIMBATORE, '9988776655');
    $coimbatore->get("/api/v1/files/{$id}")->assertNotFound();
    $coimbatore->get("/api/v1/files/{$id}/download")->assertNotFound();
    $coimbatore->post("/api/v1/files/{$id}/confirm")->assertNotFound();
});

it('counts storage per school, and for the whole organization', function () {
    $senthil = $this->makeUser('Senthil Kumar', '9840022222');
    $this->grant($senthil, MemberType::Staff, school: $this->madurai);
    $this->giveRoles($senthil, $this->madurai, ['school_admin']);
    $chennai = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $madurai = $this->signIn(self::HOST_MADURAI, '9840022222');
    $chennai->post('/api/v1/files/'.sendFile($chennai, 'test_document', 'a.pdf', pdf(), 'application/pdf').'/confirm')->assertOk();
    $madurai->post('/api/v1/files/'.sendFile($madurai, 'test_document', 'b.txt', 'Fee list', 'text/plain').'/confirm')->assertOk();

    expect($this->inSchool($this->chennai, fn () => app(FileStorage::class)->usedBytes()))->toBe(strlen(pdf()))
        ->and($this->inOrganization($this->trustA, fn () => app(FileStorage::class)->usedBytes()))->toBe(strlen(pdf()) + 8);
});

it('removes uploads that were started and never finished', function () {
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $browser->post('/api/v1/files', ['category' => 'test_photo', 'name' => 'a.jpg', 'size' => 10, 'type' => 'image/jpeg'])->assertCreated();
    $kept = sendFile($browser, 'test_photo', 'b.jpg', jpeg(), 'image/jpeg');
    $browser->post("/api/v1/files/{$kept}/confirm")->assertOk();

    $this->travel(25)->hours();
    $this->artisan('files:prune')->expectsOutput('Unfinished uploads removed: 1.')->assertSuccessful();

    expect(DB::connection('owner')->table('files')->pluck('ulid')->all())->toBe([$kept]);
});

it('speaks clamd\'s INSTREAM protocol', function () {
    [$ours, $clamd] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    fwrite($clamd, "stream: Eicar-Signature FOUND\0");
    stream_socket_shutdown($clamd, STREAM_SHUT_WR);

    $file = fopen('php://memory', 'w+');
    fwrite($file, EICAR);
    rewind($file);

    $result = (new ClamAvScanner(fn () => $ours))->scan($file);
    $sent = stream_get_contents($clamd);

    expect($result->infected)->toBeTrue()
        ->and($result->signature)->toBe('Eicar-Signature')
        ->and($sent)->toBe("zINSTREAM\0".pack('N', strlen(EICAR)).EICAR.pack('N', 0));

    expect(fn () => (new ClamAvScanner(fn () => false))->scan($file))->toThrow(ScannerUnavailable::class);
});

it('refuses to skip virus scanning on a server', function () {
    $this->app['env'] = 'production';
    config(['files.scanner' => 'skip']);
    $this->app->forgetInstance(VirusScanner::class);

    expect(fn () => app(VirusScanner::class))->toThrow(LogicException::class, 'Use clamav');

    $this->app['env'] = 'testing';
});

it('creates the monthly partitions ahead of time', function () {
    $this->artisan('partitions:ensure', ['--months' => 5])->assertSuccessful();

    $month = now()->utc()->startOfMonth()->addMonthsNoOverflow(5)->format('Y_m');
    $exists = fn (string $table) => DB::connection('owner')->selectOne('select to_regclass(?) as oid', ["public.{$table}_{$month}"])->oid !== null;

    expect($exists('audit_logs'))->toBeTrue()->and($exists('login_events'))->toBeTrue();
});
