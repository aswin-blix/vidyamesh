<?php

use App\Platform\Console\Domains\DnsLookup;
use App\Platform\Console\Implementation\Models\ImplementationItem;
use App\Platform\Console\SignUps\Mail\SignUpChangesMail;
use App\Platform\Console\SignUps\Mail\SignUpLinkMail;
use App\Platform\Console\SignUps\Mail\SignUpRejectedMail;
use App\Platform\Console\SignUps\Models\SignUp;
use App\Platform\Console\SignUps\Models\SignUpDocument;
use App\Platform\Files\Scanning\ScanResult;
use App\Platform\Files\Scanning\VirusScanner;
use App\Platform\Identity\Services\OneTimeCodes;
use App\Platform\Plans\Models\Subscription;
use App\Platform\Tenancy\Models\Domain;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\Browser;
use Tests\Support\FakeDns;
use Tests\TestCase;

/*
| Sign-up, verification and approval (decision 74).
*/

beforeEach(function () {
    $this->seedPeople();
    app()->instance(DnsLookup::class, new FakeDns);
    Mail::fake();
    // The clock is not moved before uploads: the bucket signs links against the real time.

    $client = Storage::disk('files')->getClient();
    $bucket = config('filesystems.disks.files.bucket');
    if (! $client->doesBucketExistV2($bucket)) {
        $client->createBucket(['Bucket' => $bucket]);
    }
    Storage::disk('files')->deleteDirectory('platform');

    $this->plan = $this->makePlan('basic', ['schools' => ['limit' => 1]], '300.00');
});

/** The audit log as stored, past row-level security. */
function auditRows(): Builder
{
    return DB::connection('owner')->table('audit_logs');
}

function signUpForm(array $overrides = []): array
{
    return array_replace([
        'organization_name' => 'Kaveri Educational Trust',
        'organization_type' => 'trust',
        'school_name' => 'Kaveri Vidyalaya, Tiruchirappalli',
        'board' => 'cbse',
        'affiliation_no' => '1930456',
        'udise_code' => '33200101234',
        'address' => '14, Salai Road, Thillai Nagar',
        'city' => 'Tiruchirappalli',
        'state' => 'Tamil Nadu',
        'pin_code' => '620018',
        'slug' => 'kaveri-trichy',
        'contact_name' => 'Senthil Kumaran',
        'contact_designation' => 'Correspondent',
        'contact_mobile' => '98430 12345',
        'contact_email' => 'senthil@kaveri.example',
    ], $overrides);
}

/** The private link of the newest email of this kind to this address: [sign-up ID, key]. */
function signUpLink(string $email, string $mail = SignUpLinkMail::class): array
{
    $url = null;
    Mail::assertSent($mail, function ($sent) use ($email, &$url) {
        if ($sent->hasTo($email)) {
            $url = $sent->url;
        }

        return true;
    });

    preg_match('#/sign-up/([0-9A-Z]{26})\#(.+)$#', (string) $url, $m);

    return [$m[1], $m[2]];
}

function applicant(TestCase $test, string $key): Browser
{
    return (new Browser($test, TestCase::HOST_APP))->withHeader('X-Signup-Key', $key);
}

function minimalPdf(): string
{
    return "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
}

function uploadSignUpDocument(Browser $browser, string $id, string $kind, string $name = 'letter.pdf', ?string $bytes = null, string $type = 'application/pdf'): TestResponse
{
    $bytes ??= minimalPdf();
    $start = $browser->post("/api/v1/signups/{$id}/documents", ['kind' => $kind, 'name' => $name, 'size' => strlen($bytes), 'type' => $type])->assertCreated();
    Http::withHeaders($start->json('upload.headers'))->withBody($bytes, $type)->put($start->json('upload.url'))->throw();

    return $browser->post("/api/v1/signups/{$id}/documents/{$start->json('data.id')}/confirm");
}

function signUpScanner(Closure $scan): void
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

/** Fill in a sign-up up to the point of sending it. Returns [ID, applicant browser]. */
function readySignUp(TestCase $test, array $form = []): array
{
    $form = signUpForm($form);
    (new Browser($test, TestCase::HOST_APP))->post('/api/v1/signups', $form)->assertStatus(202);
    [$id, $key] = signUpLink($form['contact_email']);
    $browser = applicant($test, $key);

    $browser->get("/api/v1/signups/{$id}")->assertOk();
    $browser->post("/api/v1/signups/{$id}/mobile-code")->assertOk();
    $mobile = '+91'.preg_replace('/\D/', '', $form['contact_mobile']);
    $browser->post("/api/v1/signups/{$id}/mobile-verify", ['code' => $test->notifier->lastCode($mobile)])->assertOk();

    foreach (['registration', 'recognition', 'authorisation'] as $kind) {
        uploadSignUpDocument($browser, $id, $kind, "{$kind}.pdf")->assertOk();
    }

    return [$id, $browser];
}

it('takes a school from the public form to a working workspace with a trial and its first administrator', function () {
    $public = $this->browser(self::HOST_APP);

    $public->get('/api/v1/signups/options')->assertOk()
        ->assertJsonPath('data.plans.0.name', $this->plan->name)
        ->assertJsonPath('data.documents', ['registration', 'recognition', 'authorisation']);

    $public->post('/api/v1/signups', signUpForm(['plan' => $this->plan->ulid]))->assertStatus(202)
        ->assertJsonPath('data.sent_to', 'senthil@kaveri.example');

    [$id, $key] = signUpLink('senthil@kaveri.example');
    $applicant = applicant($this, $key);

    // Opening the link proves the email.
    $applicant->get("/api/v1/signups/{$id}")->assertOk()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.email_verified', true)
        ->assertJsonPath('data.contact_mobile', '+919843012345')
        ->assertJsonPath('data.missing', ['mobile', 'document_registration', 'document_recognition', 'document_authorisation']);

    // Not yet: nothing confirmed.
    $applicant->post("/api/v1/signups/{$id}/submit")->assertStatus(422)->assertJsonValidationErrors('signup');

    $applicant->post("/api/v1/signups/{$id}/mobile-code")->assertOk();
    $applicant->post("/api/v1/signups/{$id}/mobile-verify", ['code' => '000000'])->assertStatus(422);
    $applicant->post("/api/v1/signups/{$id}/mobile-verify", ['code' => $this->notifier->lastCode('+919843012345')])->assertOk()
        ->assertJsonPath('data.mobile_verified', true);

    foreach (['registration', 'recognition', 'authorisation'] as $kind) {
        uploadSignUpDocument($applicant, $id, $kind, "{$kind}.pdf")->assertOk()->assertJsonPath('data.scan_status', 'clean');
    }

    $applicant->post("/api/v1/signups/{$id}/submit")->assertOk()->assertJsonPath('data.status', 'submitted');
    // Sent: no more changes.
    $applicant->put("/api/v1/signups/{$id}", signUpForm(['school_name' => 'Changed']))->assertStatus(422);

    $submitted = auditRows()->where('event', 'signup.submitted')->first();
    expect($submitted)->not->toBeNull()
        ->and($submitted->organization_id)->toBeNull()
        ->and($submitted->user_id)->toBeNull();

    // Support can look, and open the documents, but not decide.
    $support = $this->signInToConsole($this->meena, ['platform_support']);
    $list = $support->get('/api/v1/platform/signups')->assertOk()
        ->assertJsonPath('meta.waiting', 1)
        ->assertJsonPath('data.0.id', $id)
        ->assertJsonPath('data.0.plan', $this->plan->name);
    $detail = $support->get("/api/v1/platform/signups/{$id}")->assertOk()
        ->assertJsonPath('data.contact_email', 'senthil@kaveri.example')
        ->assertJsonPath('data.missing', []);
    $support->get("/api/v1/platform/signups/{$id}/documents/{$detail->json('data.documents.0.id')}")->assertOk()
        ->assertJsonPath('data.url', fn ($url) => str_contains($url, 'X-Amz-Signature'));
    $support->post("/api/v1/platform/signups/{$id}/approve", ['plan' => $this->plan->ulid, 'organization_slug' => 'kaveri-trust', 'school_slug' => 'kaveri-trichy'])
        ->assertForbidden();

    $this->switchConsoleRole($this->membershipOf($this->meena), 'super_admin');
    $support->post("/api/v1/platform/signups/{$id}/approve", ['plan' => $this->plan->ulid, 'organization_slug' => 'Kaveri-Trust', 'school_slug' => 'kaveri-trichy'])
        ->assertOk()
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.decided_by', $this->meena->name)
        ->assertJsonPath('data.organization.name', 'Kaveri Educational Trust');

    $organization = Organization::on('platform')->where('slug', 'kaveri-trust')->firstOrFail();
    $school = School::on('platform')->where('slug', 'kaveri-trichy')->firstOrFail();
    expect($organization->status->value)->toBe('active')
        ->and($organization->approved_at)->not->toBeNull()
        ->and($school->organization_id)->toBe($organization->id)
        ->and($school->status->value)->toBe('setup')
        ->and($school->affiliation_no)->toBe('1930456')
        ->and($school->udise_code)->toBe('33200101234')
        // The board, town and state go to the school's profile (decision 78).
        ->and($school->board?->value)->toBe('cbse')
        ->and($school->city)->toBe('Tiruchirappalli')
        ->and($school->state?->name)->toBe('Tamil Nadu')
        ->and(Domain::on('platform')->where('host', 'kaveri-trichy.vidyamesh.localhost')->exists())->toBeTrue();

    $subscription = Subscription::on('platform')->where('organization_id', $organization->id)->firstOrFail();
    expect($subscription->status->value)->toBe('trial')->and($subscription->plan_id)->toBe($this->plan->id);

    // The go-live checklist starts with the school; the sign-up was its first three items (decision 75).
    $items = ImplementationItem::on('platform')->where('school_id', $school->id)->pluck('status', 'key');
    expect($items)->toHaveCount(52)
        ->and($items->filter(fn ($status) => $status->value === 'done')->keys()->sort()->values()->all())->toBe(['approval', 'signup_form', 'verification_documents']);

    // The contact person is the first administrator, with a link to choose a password.
    $user = DB::connection('owner')->table('users')->where('email', 'senthil@kaveri.example')->first();
    expect($user->mobile)->toBe('+919843012345')->and($user->password)->toBeNull();
    $roles = DB::connection('owner')->table('memberships')
        ->join('role_assignments', 'role_assignments.membership_id', '=', 'memberships.id')
        ->join('roles', 'roles.id', '=', 'role_assignments.role_id')
        ->where('memberships.user_id', $user->id)->pluck('roles.template_key')->sort()->values()->all();
    expect($roles)->toBe(['group_admin', 'school_admin']);

    $welcome = $this->notifier->welcomes[$user->id];
    expect($welcome['hours'])->toBe(72)
        ->and($welcome['workspace'])->toBe('Kaveri Vidyalaya, Tiruchirappalli')
        ->and($welcome['url'])->toStartWith('http://kaveri-trichy.vidyamesh.localhost');

    parse_str((string) parse_url($welcome['url'], PHP_URL_QUERY), $query);
    $school = $this->browser('kaveri-trichy.vidyamesh.localhost');
    $school->post('/api/v1/auth/password/reset', ['token' => $query['token'], 'password' => 'Kaveri-River-2027', 'password_confirmation' => 'Kaveri-River-2027'])->assertOk();
    $school->post('/api/v1/auth/login', ['login' => 'senthil@kaveri.example', 'password' => 'Kaveri-River-2027'])->assertOk();
    $school->get('/api/v1/me')->assertOk()->assertJsonPath('data.name', 'Senthil Kumaran');

    expect(auditRows()->whereIn('event', ['signup.approved', 'organization.created', 'subscription.started'])->count())->toBe(3);
});

it('answers the public sign-up only on the app address', function () {
    $this->browser(self::HOST_CHENNAI)->post('/api/v1/signups', signUpForm())->assertNotFound();
    $this->browser(self::HOST_ADMIN)->get('/api/v1/signups/options')->assertNotFound();
    $this->browser(self::HOST_APP)->get('/api/v1/signups/options')->assertOk();
});

it('refuses a wrong key, a taken address, and forms filled in by bots', function () {
    $public = $this->browser(self::HOST_APP);

    $public->post('/api/v1/signups', signUpForm(['slug' => 'sri-vidya-chennai']))->assertStatus(422)->assertJsonValidationErrors('slug');
    $public->post('/api/v1/signups', signUpForm(['slug' => 'admin']))->assertStatus(422)->assertJsonValidationErrors('slug');
    $public->post('/api/v1/signups', signUpForm(['website' => 'http://spam.example']))->assertStatus(422)->assertJsonValidationErrors('website');
    $public->post('/api/v1/signups', signUpForm(['contact_mobile' => '12345']))->assertStatus(422)->assertJsonValidationErrors('contact_mobile');
    Mail::assertNothingSent();

    $public->post('/api/v1/signups', signUpForm())->assertStatus(202);
    [$id] = signUpLink('senthil@kaveri.example');

    applicant($this, 'not-the-key')->get("/api/v1/signups/{$id}")->assertNotFound();
    $this->browser(self::HOST_APP)->get("/api/v1/signups/{$id}")->assertNotFound();
});

it('sends a fresh link instead of a second sign-up for the same email, and the old link stops working', function () {
    $public = $this->browser(self::HOST_APP);
    $public->post('/api/v1/signups', signUpForm())->assertStatus(202);
    [$id, $first] = signUpLink('senthil@kaveri.example');

    $public->post('/api/v1/signups', signUpForm(['contact_email' => 'SENTHIL@kaveri.example', 'school_name' => 'Another']))->assertStatus(202);
    Mail::assertSent(SignUpLinkMail::class, 2);
    [$sameId, $second] = signUpLink('senthil@kaveri.example');

    expect($sameId)->toBe($id)->and(SignUp::query()->count())->toBe(1);
    applicant($this, $first)->get("/api/v1/signups/{$id}")->assertNotFound();
    applicant($this, $second)->get("/api/v1/signups/{$id}")->assertOk()->assertJsonPath('data.school_name', 'Kaveri Vidyalaya, Tiruchirappalli');
});

it('allows five new sign-ups an hour from one address', function () {
    $public = $this->browser(self::HOST_APP, '203.0.113.9');

    foreach (range(1, 5) as $n) {
        $public->post('/api/v1/signups', signUpForm(['contact_email' => "school{$n}@example.in"]))->assertStatus(202);
    }

    $public->post('/api/v1/signups', signUpForm(['contact_email' => 'school6@example.in']))->assertStatus(429);
});

it('keeps sign-up codes apart from sign-in codes', function () {
    [$id, $browser] = readySignUp($this);
    $browser->post("/api/v1/signups/{$id}/mobile-code")->assertStatus(429); // too soon after the last one

    $this->travel(2)->minutes();
    $browser->post("/api/v1/signups/{$id}/mobile-code")->assertOk();
    $code = $this->notifier->lastCode('+919843012345');

    expect(app(OneTimeCodes::class)->verify('+919843012345', $code))->toBeFalse()
        ->and(app(OneTimeCodes::class)->verify('+919843012345', $code, 'sign-up'))->toBeTrue();
});

it('checks the documents: wrong files are refused, a new one replaces the old, and an infected one does not count', function () {
    [$id, $browser] = readySignUp($this);

    // Text pretending to be a PDF.
    uploadSignUpDocument($browser, $id, 'registration', 'fake.pdf', 'just some text', 'application/pdf')->assertStatus(422);
    expect(SignUpDocument::query()->where('original_name', 'fake.pdf')->exists())->toBeFalse();

    // Five megabytes at most, said before uploading.
    $browser->post("/api/v1/signups/{$id}/documents", ['kind' => 'registration', 'name' => 'big.pdf', 'size' => 6_000_000, 'type' => 'application/pdf'])
        ->assertStatus(422);

    // A second recognition letter replaces the first, which is kept for the record.
    uploadSignUpDocument($browser, $id, 'recognition', 'recognition-2026.pdf')->assertOk();
    $current = $browser->get("/api/v1/signups/{$id}")->json('data.documents');
    expect(collect($current)->where('kind', 'recognition')->pluck('name')->all())->toBe(['recognition-2026.pdf']);
    expect(SignUpDocument::query()->where('kind', 'recognition')->whereNotNull('replaced_at')->count())->toBe(1);

    // An infected authorisation letter is removed and the sign-up cannot be sent.
    signUpScanner(fn () => ScanResult::infected('Eicar-Signature'));
    uploadSignUpDocument($browser, $id, 'authorisation', 'authorisation-new.pdf')->assertOk()->assertJsonPath('data.scan_status', 'infected');
    $infected = SignUpDocument::query()->where('original_name', 'authorisation-new.pdf')->firstOrFail();
    expect(Storage::disk('files')->exists($infected->path))->toBeFalse();
    $browser->get("/api/v1/signups/{$id}")->assertJsonPath('data.missing', ['document_authorisation']);
    $browser->post("/api/v1/signups/{$id}/submit")->assertStatus(422);
});

it('asks for changes with a note; the applicant corrects and sends again, and a new number must be confirmed', function () {
    [$id, $browser] = readySignUp($this);
    $browser->post("/api/v1/signups/{$id}/submit")->assertOk();

    $staff = $this->signInToConsole($this->meena, ['super_admin']);
    $staff->post("/api/v1/platform/signups/{$id}/request-changes", ['reason' => 'The recognition letter is for another school.'])->assertOk()
        ->assertJsonPath('data.status', 'changes_requested');

    Mail::assertSent(SignUpChangesMail::class, fn ($mail) => $mail->note === 'The recognition letter is for another school.');
    [, $key] = signUpLink('senthil@kaveri.example', SignUpChangesMail::class);
    $again = applicant($this, $key);

    $again->get("/api/v1/signups/{$id}")->assertOk()->assertJsonPath('data.review_note', 'The recognition letter is for another school.');
    $again->put("/api/v1/signups/{$id}", signUpForm(['contact_mobile' => '9843099999']))->assertOk()
        ->assertJsonPath('data.mobile_verified', false)
        ->assertJsonPath('data.missing', ['mobile']);

    $again->post("/api/v1/signups/{$id}/mobile-code")->assertOk();
    $again->post("/api/v1/signups/{$id}/mobile-verify", ['code' => $this->notifier->lastCode('+919843099999')])->assertOk();
    $again->post("/api/v1/signups/{$id}/submit")->assertOk()->assertJsonPath('data.status', 'submitted');

    expect(auditRows()->where('event', 'signup.resubmitted')->exists())->toBeTrue()
        ->and(auditRows()->where('event', 'signup.changes_requested')->value('reason'))->toBe('The recognition letter is for another school.');
});

it('rejects with a reason, and a rejected sign-up is closed', function () {
    [$id, $browser] = readySignUp($this);
    $browser->post("/api/v1/signups/{$id}/submit")->assertOk();

    $staff = $this->signInToConsole($this->meena, ['super_admin']);
    $staff->post("/api/v1/platform/signups/{$id}/reject", [])->assertStatus(422);
    $staff->post("/api/v1/platform/signups/{$id}/reject", ['reason' => 'No recognition from the state board.'])->assertOk()
        ->assertJsonPath('data.status', 'rejected');

    Mail::assertSent(SignUpRejectedMail::class, fn ($mail) => $mail->hasTo('senthil@kaveri.example') && $mail->reason === 'No recognition from the state board.');
    $staff->post("/api/v1/platform/signups/{$id}/approve", ['plan' => $this->plan->ulid, 'organization_slug' => 'kaveri-trust', 'school_slug' => 'kaveri-trichy'])
        ->assertStatus(422);
    $browser->post("/api/v1/signups/{$id}/mobile-code")->assertStatus(422);

    // A new sign-up from the same email starts afresh.
    $this->browser(self::HOST_APP)->post('/api/v1/signups', signUpForm())->assertStatus(202);
    expect(SignUp::query()->count())->toBe(2);
});

it('creates nothing when an address is taken at approval, and reuses an existing person', function () {
    [$id, $browser] = readySignUp($this, ['contact_email' => $this->priya->email, 'contact_mobile' => '9123400000']);
    $browser->post("/api/v1/signups/{$id}/submit")->assertOk();
    $staff = $this->signInToConsole($this->meena, ['super_admin']);
    $organizations = Organization::on('platform')->count();

    $staff->post("/api/v1/platform/signups/{$id}/approve", ['plan' => $this->plan->ulid, 'organization_slug' => 'kaveri-trust', 'school_slug' => 'sri-vidya-chennai'])
        ->assertStatus(422)->assertJsonValidationErrors('school_slug');
    $staff->post("/api/v1/platform/signups/{$id}/approve", ['plan' => $this->plan->ulid, 'organization_slug' => 'same', 'school_slug' => 'same'])
        ->assertStatus(422)->assertJsonValidationErrors('organization_slug');
    expect(Organization::on('platform')->count())->toBe($organizations);

    $staff->post("/api/v1/platform/signups/{$id}/approve", ['plan' => $this->plan->ulid, 'organization_slug' => 'kaveri-trust', 'school_slug' => 'kaveri-trichy'])->assertOk();

    // Priya keeps her account and password; the welcome sends her to sign in.
    expect(DB::connection('owner')->table('users')->where('email', $this->priya->email)->count())->toBe(1);
    expect($this->notifier->welcomes[$this->priya->id]['hours'])->toBeNull()
        ->and($this->notifier->welcomes[$this->priya->id]['url'])->toBe('http://kaveri-trichy.vidyamesh.localhost/sign-in');
});

it('deletes sign-ups nobody finished, with their documents, and keeps sent ones', function () {
    [$draftId] = readySignUp($this, ['contact_email' => 'draft@example.in', 'contact_mobile' => '9843011111']);
    [$sentId, $sent] = readySignUp($this, ['contact_email' => 'sent@example.in', 'contact_mobile' => '9843022222']);
    $sent->post("/api/v1/signups/{$sentId}/submit")->assertOk();
    $this->browser(self::HOST_APP)->post('/api/v1/signups', signUpForm(['contact_email' => 'never@example.in']))->assertStatus(202);

    $paths = SignUpDocument::query()->whereHas('signUp', fn ($q) => $q->where('ulid', $draftId))->pluck('path');
    expect($paths)->toHaveCount(3);

    $this->travel(8)->days();
    Artisan::call('signups:prune');
    expect(SignUp::query()->where('contact_email', 'never@example.in')->exists())->toBeFalse()
        ->and(SignUp::query()->where('ulid', $draftId)->exists())->toBeTrue();

    $this->travel(60)->days();
    Artisan::call('signups:prune');
    expect(SignUp::query()->where('ulid', $draftId)->exists())->toBeFalse()
        ->and(SignUp::query()->where('ulid', $sentId)->exists())->toBeTrue();
    foreach ($paths as $path) {
        expect(Storage::disk('files')->exists($path))->toBeFalse();
    }
});

it('checks recent custom domains every hour without anyone pressing Check now', function () {
    $staff = $this->signInToConsole($this->meena, ['super_admin']);
    $this->subscribe($this->trustA, $this->makePlan('domains', ['custom_domains' => ['enabled' => true]]));
    $staff->post("/api/v1/platform/schools/{$this->chennai->ulid}/domains", ['host' => 'www.srividya.example'])->assertCreated();

    Artisan::call('domains:check');
    expect(Domain::on('platform')->where('host', 'www.srividya.example')->value('verified_at'))->toBeNull();

    app(DnsLookup::class)->cnames['www.srividya.example'] = ['domains.vidyamesh.localhost'];
    Artisan::call('domains:check');
    expect(Domain::on('platform')->where('host', 'www.srividya.example')->value('verified_at'))->not->toBeNull()
        ->and(auditRows()->where('event', 'domain.verified')->whereNull('user_id')->exists())->toBeTrue();
});
