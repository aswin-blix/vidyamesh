<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

beforeEach(fn () => $this->seedPeople());

it('lists the devices a person is signed in on and marks the current one', function () {
    $laptop = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $devices = $laptop->get('/api/v1/auth/devices')->assertOk()->json('data');

    expect($devices)->toHaveCount(2);
    expect(collect($devices)->where('current', true))->toHaveCount(1);
});

it('signs another device out, and its session stops working', function () {
    $laptop = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $phone = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $other = collect($laptop->get('/api/v1/auth/devices')->json('data'))->firstWhere('current', false);
    $laptop->delete('/api/v1/auth/devices/'.$other['id'])->assertOk();

    $phone->get('/api/v1/me')->assertUnauthorized();
    $laptop->get('/api/v1/me')->assertOk();
});

it('cannot sign out someone else\'s device', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $lakshmi = $this->signIn(self::HOST_CHENNAI, 'lakshmi@srividya.example');
    $lakshmiDevice = $lakshmi->get('/api/v1/auth/devices')->json('data.0.id');

    $priya->delete('/api/v1/auth/devices/'.$lakshmiDevice)->assertNotFound();
    $lakshmi->get('/api/v1/me')->assertOk();
});

it('signs out every other device at once', function () {
    $laptop = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $phone = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $tablet = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $laptop->delete('/api/v1/auth/devices/others')->assertOk()->assertJsonPath('signed_out', 2);

    $phone->get('/api/v1/me')->assertUnauthorized();
    $tablet->get('/api/v1/me')->assertUnauthorized();
    $laptop->get('/api/v1/me')->assertOk();
});

it('changes the password with the current one and signs other devices out', function () {
    $laptop = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $phone = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $laptop->put('/api/v1/auth/password', [
        'current_password' => 'not-my-password', 'password' => 'Mango-Season-2027', 'password_confirmation' => 'Mango-Season-2027',
    ])->assertStatus(422);

    $laptop->put('/api/v1/auth/password', [
        'current_password' => self::PASSWORD, 'password' => 'Mango-Season-2027', 'password_confirmation' => 'Mango-Season-2027',
    ])->assertOk();

    $phone->get('/api/v1/me')->assertUnauthorized();
    $laptop->get('/api/v1/me')->assertOk();
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example', 'Mango-Season-2027');
});

it('refuses weak passwords', function (string $password) {
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')->put('/api/v1/auth/password', [
        'current_password' => self::PASSWORD, 'password' => $password, 'password_confirmation' => $password,
    ])->assertStatus(422)->assertJsonValidationErrors('password');
})->with([
    'too short' => 'Short-1',
    'common' => 'password@123',
    'common in capitals' => 'WELCOME@123',
    'the mobile number' => 'x9876543210x',
    'the email name' => 'priya-rocks-2027',
    'the name' => 'Raghavan-2027!',
]);

it('sends a reset link only to people who belong at this address, with the same reply for everyone', function () {
    $reply = fn (string $host, string $login) => $this->browser($host)->post('/api/v1/auth/password/forgot', ['login' => $login])->assertOk()->json('message');

    expect($reply(self::HOST_CHENNAI, 'priya@srividya.example'))->toBe(__('auth.reset_sent'));
    expect($reply(self::HOST_CHENNAI, 'nobody@srividya.example'))->toBe(__('auth.reset_sent'));
    expect($reply(self::HOST_COIMBATORE, 'priya@srividya.example'))->toBe(__('auth.reset_sent'));
    expect($reply(self::HOST_APP, 'priya@srividya.example'))->toBe(__('auth.reset_sent'));

    expect(array_keys($this->notifier->resetLinks))->toBe([$this->priya->id]);
    expect($this->notifier->resetLinks[$this->priya->id])->toHaveCount(1);
    expect($this->notifier->resetLinks[$this->priya->id][0])->toStartWith('http://'.self::HOST_CHENNAI.'/reset-password?token=');
});

it('resets the password once with the link, and signs the person out everywhere', function () {
    $session = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/password/forgot', ['login' => '9876543210']);
    $token = $this->notifier->lastResetToken($this->priya);

    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/password/reset', [
        'token' => $token, 'password' => 'password@123', 'password_confirmation' => 'password@123',
    ])->assertStatus(422)->assertJsonValidationErrors('password');

    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/password/reset', [
        'token' => $token, 'password' => 'Mango-Season-2027', 'password_confirmation' => 'Mango-Season-2027',
    ])->assertOk();

    $session->get('/api/v1/me')->assertUnauthorized();
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example', 'Mango-Season-2027');

    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/password/reset', [
        'token' => $token, 'password' => 'Another-Pass-2027', 'password_confirmation' => 'Another-Pass-2027',
    ])->assertStatus(422)->assertJsonValidationErrors('token');

    expect(Hash::check('Mango-Season-2027', DB::connection('platform')->table('users')->where('id', $this->priya->id)->value('password')))->toBeTrue();
});

it('expires a reset link after thirty minutes', function () {
    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/password/forgot', ['login' => '9876543210']);
    $token = $this->notifier->lastResetToken($this->priya);

    $this->travel(31)->minutes();

    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/password/reset', [
        'token' => $token, 'password' => 'Mango-Season-2027', 'password_confirmation' => 'Mango-Season-2027',
    ])->assertStatus(422);
});

it('lets a reset link clear a lockout', function () {
    $browser = $this->browser(self::HOST_CHENNAI);
    foreach (range(1, 5) as $try) {
        $browser->post('/api/v1/auth/login', ['login' => 'priya@srividya.example', 'password' => "wrong-{$try}-password"]);
    }
    $browser->post('/api/v1/auth/password/forgot', ['login' => 'priya@srividya.example']);

    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/password/reset', [
        'token' => $this->notifier->lastResetToken($this->priya), 'password' => 'Mango-Season-2027', 'password_confirmation' => 'Mango-Season-2027',
    ])->assertOk();

    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example', 'Mango-Season-2027');
});
