<?php

use App\Platform\Identity\Enums\MemberType;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\Browser;

beforeEach(function () {
    $this->seedPeople();

    // Reports the tenant context a request ran in.
    Route::middleware(['api', 'tenant', 'auth:sanctum', 'member'])->get('/api/v1/test-where', function (Tenancy $tenancy) {
        $context = $tenancy->require();

        return ['scope' => $context->scope->value, 'school_id' => $context->schoolId, 'user_id' => $context->userId];
    });
});

function appSignIn($test, string $mobile): array
{
    $app = new Browser($test, $test::HOST_APP);
    $app->post('/api/v1/auth/otp/request', ['mobile' => $mobile])->assertOk();

    $response = $app->post('/api/v1/auth/otp/verify', [
        'mobile' => $mobile,
        'code' => $test->notifier->lastCode('+91'.substr(preg_replace('/\D/', '', $mobile), -10)),
        'device_name' => 'Redmi Note 13',
        'platform' => 'android',
        'push_token' => 'fcm-token-123',
        'app_version' => '1.0.0',
    ])->assertOk();

    return [$app->withToken($response->json('token')), $response];
}

it('signs in on the app address, gives a token, and lists every school the person belongs to', function () {
    $this->grant($this->ramesh, MemberType::Guardian, school: $this->coimbatore);

    [, $response] = appSignIn($this, '9123456780');

    expect($response->json('token'))->toMatch('/^\d+\|vm_[A-Za-z0-9]+$/');
    expect(collect($response->json('data.memberships'))->pluck('school.name')->sort()->values()->all())
        ->toBe(['Bharathi Vidyalaya', 'Sri Vidya Matriculation School, Chennai']);
});

it('works in a school only when the X-School header names one of the person\'s own schools', function () {
    [$app] = appSignIn($this, '9123456780');

    $app->get('/api/v1/me')->assertOk();
    $app->get('/api/v1/test-where')->assertStatus(400);

    $app->withHeader('X-School', $this->chennai->ulid)->get('/api/v1/test-where')
        ->assertOk()
        ->assertJsonPath('scope', 'school')
        ->assertJsonPath('school_id', $this->chennai->id)
        ->assertJsonPath('user_id', $this->ramesh->id);

    $app->withHeader('X-School', $this->coimbatore->ulid)->get('/api/v1/test-where')->assertForbidden();
    $app->withHeader('X-School', $this->madurai->ulid)->get('/api/v1/test-where')->assertForbidden();
    $app->withHeader('X-School', '01JNOSUCHSCHOOL000000000000')->get('/api/v1/test-where')->assertForbidden();
});

it('lets an organization admin enter any school of the organization from the app', function () {
    $this->lakshmi->forceFill(['mobile' => '+919444455555'])->save();
    [$app] = appSignIn($this, '9444455555');

    $app->withHeader('X-School', $this->madurai->ulid)->get('/api/v1/test-where')->assertOk()->assertJsonPath('school_id', $this->madurai->id);
    $app->withHeader('X-School', $this->coimbatore->ulid)->get('/api/v1/test-where')->assertForbidden();
});

it('does not let a token choose its school on a school\'s own address', function () {
    [$app] = appSignIn($this, '9123456780');

    // On the Chennai address the host decides; a header naming another school changes nothing.
    $onChennai = $app->copyTo(self::HOST_CHENNAI)->withHeader('X-School', $this->coimbatore->ulid);
    $onChennai->get('/api/v1/test-where')->assertOk()->assertJsonPath('school_id', $this->chennai->id);

    $app->copyTo(self::HOST_COIMBATORE)->get('/api/v1/test-where')->assertForbidden();
});

it('stores the device, and the token only as a hash', function () {
    [, $response] = appSignIn($this, '9123456780');
    $plain = explode('|', $response->json('token'))[1];

    $device = DB::connection('platform')->table('user_devices')->where('user_id', $this->ramesh->id)->first();
    expect($device->name)->toBe('Redmi Note 13');
    expect($device->platform)->toBe('android');
    expect($device->push_token)->not->toBe('fcm-token-123');

    $token = DB::connection('platform')->table('personal_access_tokens')->first();
    expect($token->token)->toBe(hash('sha256', $plain));
    expect($token->user_device_id)->toBe($device->id);
    expect(now()->diffInDays($token->expires_at))->toBeGreaterThan(89);
});

it('extends a token for ninety days from its last use', function () {
    [$app] = appSignIn($this, '9123456780');

    $this->travel(60)->days();
    $app->get('/api/v1/me')->assertOk();
    $this->travel(60)->days();
    $app->get('/api/v1/me')->assertOk();

    $this->travel(91)->days();
    $app->get('/api/v1/me')->assertUnauthorized();
});

it('signs out the phone and the token stops working', function () {
    [$app] = appSignIn($this, '9123456780');

    $app->post('/api/v1/auth/logout')->assertOk();
    $app->get('/api/v1/me')->assertUnauthorized();
    expect(DB::connection('platform')->table('personal_access_tokens')->count())->toBe(0);
});

it('signs staff in with a password on the app too', function () {
    $response = $this->browser(self::HOST_APP)->post('/api/v1/auth/login', [
        'login' => 'priya@srividya.example', 'password' => self::PASSWORD, 'device_name' => 'iPhone 15', 'platform' => 'ios',
    ])->assertOk();

    expect($response->json('token'))->toBeString();
});

it('never issues a token on a school\'s web address', function () {
    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/login', [
        'login' => 'priya@srividya.example', 'password' => self::PASSWORD, 'device_name' => 'Laptop',
    ])->assertOk()->assertJsonMissingPath('token');
});

it('ignores a made-up token', function () {
    $this->browser(self::HOST_APP)->withToken('1|made-up-token')->get('/api/v1/me')->assertUnauthorized();
});
