<?php

use App\Platform\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(fn () => $this->seedPeople());

it('turns on two-step sign-in in two steps and shows the recovery codes once', function () {
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $setup = $browser->post('/api/v1/auth/2fa/enable', ['password' => self::PASSWORD])->assertOk();
    expect($setup->json('otpauth_uri'))->toStartWith('otpauth://totp/Vidyamesh');
    expect($setup->json('qr_code'))->toStartWith('data:image/svg+xml;base64,');

    $secret = $setup->json('secret');
    expect(User::on('platform')->find($this->priya->id)->hasTwoFactor())->toBeFalse();

    $browser->post('/api/v1/auth/2fa/confirm', ['code' => '000000'])->assertStatus(422);
    $codes = $browser->post('/api/v1/auth/2fa/confirm', ['code' => $this->totp($secret)])->assertOk()->json('recovery_codes');

    expect($codes)->toHaveCount(8);
    expect(User::on('platform')->find($this->priya->id)->hasTwoFactor())->toBeTrue();
    $browser->get('/api/v1/me')->assertJsonPath('data.two_factor_enabled', true);
});

it('needs the current password to turn it on', function () {
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')
        ->post('/api/v1/auth/2fa/enable', ['password' => 'wrong-password-1'])
        ->assertStatus(422);
});

it('asks for the authenticator code after the password, and only then signs in', function () {
    $secret = $this->giveTwoFactor($this->priya);
    $browser = $this->browser(self::HOST_CHENNAI);

    $challenge = $browser->post('/api/v1/auth/login', ['login' => 'priya@srividya.example', 'password' => self::PASSWORD])
        ->assertOk()
        ->assertJsonPath('two_factor', true)
        ->assertJsonMissingPath('data')
        ->json('challenge');

    $browser->get('/api/v1/me')->assertUnauthorized();

    $browser->post('/api/v1/auth/two-factor', ['challenge' => $challenge, 'code' => $this->totp($secret)])
        ->assertOk()
        ->assertJsonPath('data.name', 'Priya Raghavan');

    $browser->get('/api/v1/me')->assertOk();
});

it('refuses an authenticator code that has already been used', function () {
    $secret = $this->giveTwoFactor($this->priya);
    $code = $this->totp($secret);

    $first = $this->browser(self::HOST_CHENNAI);
    $challenge = $first->post('/api/v1/auth/login', ['login' => 'priya@srividya.example', 'password' => self::PASSWORD])->json('challenge');
    $first->post('/api/v1/auth/two-factor', ['challenge' => $challenge, 'code' => $code])->assertOk();

    $second = $this->browser(self::HOST_CHENNAI);
    $challenge = $second->post('/api/v1/auth/login', ['login' => 'priya@srividya.example', 'password' => self::PASSWORD])->json('challenge');
    $second->post('/api/v1/auth/two-factor', ['challenge' => $challenge, 'code' => $code])->assertStatus(422);
});

it('accepts each recovery code once', function () {
    $this->giveTwoFactor($this->priya);

    $signInWith = function (string $recovery) {
        $browser = $this->browser(self::HOST_CHENNAI);
        $challenge = $browser->post('/api/v1/auth/login', ['login' => 'priya@srividya.example', 'password' => self::PASSWORD])->json('challenge');

        return $browser->post('/api/v1/auth/two-factor', ['challenge' => $challenge, 'recovery_code' => $recovery]);
    };

    $signInWith('AAAAA-BBBBB')->assertOk();
    $signInWith('aaaaa-bbbbb')->assertStatus(422);
    $signInWith('ccccc-ddddd')->assertOk();
});

it('ties a challenge to the address and network it was issued on', function () {
    $secret = $this->giveTwoFactor($this->lakshmi);
    $browser = $this->browser(self::HOST_CHENNAI);
    $challenge = $browser->post('/api/v1/auth/login', ['login' => 'lakshmi@srividya.example', 'password' => self::PASSWORD])->json('challenge');

    $this->browser(self::HOST_MADURAI)->post('/api/v1/auth/two-factor', ['challenge' => $challenge, 'code' => $this->totp($secret)])->assertStatus(422);
    $this->browser(self::HOST_CHENNAI, '198.51.100.4')->post('/api/v1/auth/two-factor', ['challenge' => $challenge, 'code' => $this->totp($secret)])->assertStatus(422);
});

it('locks the login after five wrong authenticator codes', function () {
    $secret = $this->giveTwoFactor($this->priya);
    $browser = $this->browser(self::HOST_CHENNAI);
    $challenge = $browser->post('/api/v1/auth/login', ['login' => 'priya@srividya.example', 'password' => self::PASSWORD])->json('challenge');

    foreach (range(1, 4) as $try) {
        $browser->post('/api/v1/auth/two-factor', ['challenge' => $challenge, 'code' => '000000'])->assertStatus(422);
    }
    $browser->post('/api/v1/auth/two-factor', ['challenge' => $challenge, 'code' => '000000'])->assertStatus(429);
    $browser->post('/api/v1/auth/two-factor', ['challenge' => $challenge, 'code' => $this->totp($secret)])->assertStatus(429);
});

it('expires a challenge after five minutes', function () {
    $secret = $this->giveTwoFactor($this->priya);
    $browser = $this->browser(self::HOST_CHENNAI);
    $challenge = $browser->post('/api/v1/auth/login', ['login' => 'priya@srividya.example', 'password' => self::PASSWORD])->json('challenge');

    $this->travel(6)->minutes();

    $browser->post('/api/v1/auth/two-factor', ['challenge' => $challenge, 'code' => $this->totp($secret)])->assertStatus(422);
});

it('asks for the authenticator code after a one-time code too', function () {
    $this->ramesh->forceFill(['password' => self::PASSWORD])->save();
    $this->giveTwoFactor($this->ramesh);
    $browser = $this->browser(self::HOST_CHENNAI);

    $browser->post('/api/v1/auth/otp/request', ['mobile' => '9123456780']);
    $browser->post('/api/v1/auth/otp/verify', ['mobile' => '9123456780', 'code' => $this->notifier->lastCode('+919123456780')])
        ->assertOk()
        ->assertJsonPath('two_factor', true);
});

it('requires platform staff to set up two-step sign-in before using the console', function () {
    Route::middleware(['api', 'tenant', 'auth:sanctum', 'member'])->get('/api/v1/test-console', fn () => ['ok' => true]);

    $browser = $this->signIn(self::HOST_ADMIN, 'meena@vidyamesh.example');

    $browser->get('/api/v1/test-console')->assertForbidden();
    $browser->get('/api/v1/me')->assertOk();

    $secret = $browser->post('/api/v1/auth/2fa/enable', ['password' => self::PASSWORD])->json('secret');
    $browser->post('/api/v1/auth/2fa/confirm', ['code' => $this->totp($secret)])->assertOk();

    $browser->get('/api/v1/test-console')->assertOk();
});

it('does not let platform staff turn it off', function () {
    $secret = $this->giveTwoFactor($this->meena);
    $browser = $this->browser(self::HOST_ADMIN);
    $challenge = $browser->post('/api/v1/auth/login', ['login' => 'meena@vidyamesh.example', 'password' => self::PASSWORD])->json('challenge');
    $browser->post('/api/v1/auth/two-factor', ['challenge' => $challenge, 'code' => $this->totp($secret)])->assertOk();

    $browser->post('/api/v1/auth/2fa/disable', ['password' => self::PASSWORD])->assertStatus(422);
});

it('lets staff turn it off with their password', function () {
    $secret = $this->giveTwoFactor($this->priya);
    $browser = $this->browser(self::HOST_CHENNAI);
    $challenge = $browser->post('/api/v1/auth/login', ['login' => 'priya@srividya.example', 'password' => self::PASSWORD])->json('challenge');
    $browser->post('/api/v1/auth/two-factor', ['challenge' => $challenge, 'code' => $this->totp($secret)])->assertOk();

    $browser->post('/api/v1/auth/2fa/disable', ['password' => self::PASSWORD])->assertOk();

    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/login', ['login' => 'priya@srividya.example', 'password' => self::PASSWORD])
        ->assertOk()->assertJsonMissingPath('two_factor');
});

it('keeps the secret encrypted at rest', function () {
    $secret = $this->giveTwoFactor($this->priya);

    $stored = DB::connection('platform')->table('users')->where('id', $this->priya->id)->first();

    expect($stored->two_factor_secret)->not->toContain($secret);
    expect($stored->two_factor_recovery_codes)->not->toContain('aaaaa-bbbbb');
});
