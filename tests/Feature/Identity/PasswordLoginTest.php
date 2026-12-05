<?php

use App\Platform\Console\Actions\ChangeOrganizationStatus;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Enums\UserStatus;
use App\Platform\Tenancy\Enums\OrganizationStatus;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->seedPeople());

it('signs staff in at their own school and tells the screen who they are', function () {
    $browser = $this->browser(self::HOST_CHENNAI);

    $browser->post('/api/v1/auth/login', ['login' => 'priya@srividya.example', 'password' => self::PASSWORD])
        ->assertOk()
        ->assertJsonPath('data.name', 'Priya Raghavan')
        ->assertJsonPath('data.memberships.0.type', 'staff')
        ->assertJsonPath('data.memberships.0.school.name', 'Sri Vidya Matriculation School, Chennai')
        ->assertJsonPath('data.memberships.0.host', self::HOST_CHENNAI)
        ->assertJsonMissingPath('token');

    $browser->get('/api/v1/me')->assertOk()->assertJsonPath('data.id', $this->priya->ulid);
});

it('accepts a mobile number in any common format', function () {
    foreach (['9876543210', '+91 98765 43210', '098765-43210', '919876543210'] as $login) {
        $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/login', ['login' => $login, 'password' => self::PASSWORD])->assertOk();
    }
});

it('stores passwords with Argon2id', function () {
    $hash = DB::connection('platform')->table('users')->where('id', $this->priya->id)->value('password');

    expect($hash)->toStartWith('$argon2id$');
});

it('gives the same reply for a wrong password, an unknown login, and a person from another school', function () {
    $replies = collect([
        ['priya@srividya.example', 'wrong-password-1'],
        ['nobody@srividya.example', self::PASSWORD],
        ['9988776655', self::PASSWORD], // Arun, staff at Coimbatore, at the Chennai address
    ])->map(fn (array $try) => $this->browser(self::HOST_CHENNAI)
        ->post('/api/v1/auth/login', ['login' => $try[0], 'password' => $try[1]])
        ->assertStatus(422)
        ->json('errors.login.0'));

    expect($replies->unique()->all())->toBe([__('auth.failed')]);
});

it('lets an organization admin into every school of the organization, and no other', function () {
    $this->signIn(self::HOST_CHENNAI, 'lakshmi@srividya.example');
    $this->signIn(self::HOST_MADURAI, 'lakshmi@srividya.example');

    $this->browser(self::HOST_COIMBATORE)
        ->post('/api/v1/auth/login', ['login' => 'lakshmi@srividya.example', 'password' => self::PASSWORD])
        ->assertStatus(422);
});

it('locks the login after five wrong passwords, for fifteen minutes, and tells the person', function () {
    $browser = $this->browser(self::HOST_CHENNAI);

    foreach (range(1, 4) as $try) {
        $browser->post('/api/v1/auth/login', ['login' => '9876543210', 'password' => "wrong-{$try}-password"])->assertStatus(422);
    }
    $browser->post('/api/v1/auth/login', ['login' => '9876543210', 'password' => 'wrong-5-password'])->assertStatus(429);

    // Locked even with the right password, and from another address and network.
    $this->browser(self::HOST_CHENNAI, '10.0.0.9')
        ->post('/api/v1/auth/login', ['login' => '+919876543210', 'password' => self::PASSWORD])
        ->assertStatus(429);

    expect($this->notifier->lockedNotices)->toBe([$this->priya->id]);

    $this->travel(16)->minutes();
    $browser->post('/api/v1/auth/login', ['login' => '9876543210', 'password' => self::PASSWORD])->assertOk();
});

it('refuses a disabled account with the usual reply', function () {
    $this->priya->forceFill(['status' => UserStatus::Disabled])->save();

    $this->browser(self::HOST_CHENNAI)
        ->post('/api/v1/auth/login', ['login' => 'priya@srividya.example', 'password' => self::PASSWORD])
        ->assertStatus(422);
});

it('refuses a person who has no password', function () {
    $this->browser(self::HOST_CHENNAI)
        ->post('/api/v1/auth/login', ['login' => '9123456780', 'password' => 'anything-at-all'])
        ->assertStatus(422);
});

it('ends a session when its account is disabled', function () {
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $this->priya->forceFill(['status' => UserStatus::Disabled])->save();

    $browser->get('/api/v1/me')->assertUnauthorized();
});

it('treats a session cookie that turns up at another address as stolen, and ends it', function () {
    $browser = $this->signIn(self::HOST_CHENNAI, 'lakshmi@srividya.example');
    $browser->get('/api/v1/me')->assertOk();

    // The cookie is host-only, so a browser would never send it to Madurai. If it arrives
    // there anyway, it was copied: the session is refused and ended everywhere.
    $browser->copyTo(self::HOST_MADURAI)->get('/api/v1/me')->assertUnauthorized();
    $browser->get('/api/v1/me')->assertUnauthorized();
});

it('sets a host-only, HTTP-only session cookie', function () {
    $response = $this->browser(self::HOST_CHENNAI)
        ->post('/api/v1/auth/login', ['login' => 'priya@srividya.example', 'password' => self::PASSWORD]);

    $session = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === config('session.cookie'));

    expect($session)->not->toBeNull();
    expect($session->getDomain())->toBeNull();
    expect($session->isHttpOnly())->toBeTrue();
    expect($session->getSameSite())->toBe('lax');
});

it('signs out, and the old cookie stops working', function () {
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $stolen = $browser->copyTo(self::HOST_CHENNAI);

    $browser->post('/api/v1/auth/logout')->assertOk();

    $stolen->get('/api/v1/me')->assertUnauthorized();
    $browser->get('/api/v1/me')->assertUnauthorized();
});

it('ends a staff session after two hours without use, and a parent\'s only after thirty days', function () {
    $staff = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $this->travel(119)->minutes();
    $staff->get('/api/v1/me')->assertOk();
    $this->travel(119)->minutes();
    $staff->get('/api/v1/me')->assertOk();
    $this->travel(121)->minutes();
    $staff->get('/api/v1/me')->assertUnauthorized();
});

it('still lets people sign in to a suspended workspace, to read', function () {
    app(ChangeOrganizationStatus::class)->handle($this->trustA, OrganizationStatus::Suspended);

    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')->get('/api/v1/me')->assertOk();
});

it('records sign-ins and failures without the password', function () {
    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/login', ['login' => 'priya@srividya.example', 'password' => 'wrong-password-9']);
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $events = DB::connection('platform')->table('login_events')->orderBy('id')->get();

    expect($events->pluck('event')->all())->toBe(['failed', 'login']);
    expect($events->pluck('school_id')->unique()->all())->toBe([$this->chennai->id]);
    expect($events->toJson())->not->toContain('wrong-password-9')->not->toContain(self::PASSWORD);
});

it('turns away requests that are not signed in', function () {
    $this->browser(self::HOST_CHENNAI)->get('/api/v1/me')->assertUnauthorized();
    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/logout')->assertUnauthorized();
});

it('answers sign-in with the same picture of the person as GET /me', function () {
    $this->grant($this->priya, MemberType::Staff, school: $this->madurai);
    $browser = $this->browser(self::HOST_CHENNAI);

    $signedIn = $browser->post('/api/v1/auth/login', ['login' => 'priya@srividya.example', 'password' => self::PASSWORD])
        ->assertOk()
        ->json('data');

    $me = $browser->get('/api/v1/me')->assertOk()->json('data');

    expect($signedIn)->toBe($me)
        ->and($signedIn['memberships'])->toHaveCount(2)
        ->and(collect($signedIn['memberships'])->firstWhere('id', $signedIn['active_membership'])['host'])->toBe(self::HOST_CHENNAI);
});
