<?php

use App\Platform\Identity\Enums\MemberType;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->seedPeople());

const RAMESH = '+919123456780';

it('signs a parent in with a code sent to their mobile', function () {
    $browser = $this->browser(self::HOST_CHENNAI);

    $browser->post('/api/v1/auth/otp/request', ['mobile' => '91234 56780'])
        ->assertOk()
        ->assertJsonPath('message', __('auth.otp_sent'));

    $code = $this->notifier->lastCode(RAMESH);
    expect($code)->toMatch('/^\d{6}$/');

    $browser->post('/api/v1/auth/otp/verify', ['mobile' => '9123456780', 'code' => $code])
        ->assertOk()
        ->assertJsonPath('data.name', 'Ramesh Kumar')
        ->assertJsonPath('data.memberships.0.type', 'guardian');

    $browser->get('/api/v1/me')->assertOk();
    expect(DB::connection('platform')->table('users')->where('id', $this->ramesh->id)->value('mobile_verified_at'))->not->toBeNull();
});

it('gives the same reply for an unknown number, and sends nothing', function () {
    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/otp/request', ['mobile' => '7000000001'])
        ->assertOk()
        ->assertJsonPath('message', __('auth.otp_sent'));

    expect($this->notifier->codes)->toBe([]);
});

it('does not make a school pay for codes to people who do not belong to it', function () {
    // Arun is staff at Coimbatore. At the Chennai address, no code is sent.
    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/otp/request', ['mobile' => '9988776655'])->assertOk();

    expect($this->notifier->codes)->toBe([]);
});

it('never sends codes on the platform console', function () {
    $this->grant($this->ramesh, MemberType::Platform);

    $this->browser(self::HOST_ADMIN)->post('/api/v1/auth/otp/request', ['mobile' => '9123456780'])->assertOk();

    expect($this->notifier->codes)->toBe([]);
});

it('uses a code once', function () {
    $browser = $this->browser(self::HOST_CHENNAI);
    $browser->post('/api/v1/auth/otp/request', ['mobile' => '9123456780']);
    $code = $this->notifier->lastCode(RAMESH);

    $browser->post('/api/v1/auth/otp/verify', ['mobile' => '9123456780', 'code' => $code])->assertOk();
    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/otp/verify', ['mobile' => '9123456780', 'code' => $code])->assertStatus(422);
});

it('expires a code after five minutes', function () {
    $browser = $this->browser(self::HOST_CHENNAI);
    $browser->post('/api/v1/auth/otp/request', ['mobile' => '9123456780']);
    $code = $this->notifier->lastCode(RAMESH);

    $this->travel(6)->minutes();

    $browser->post('/api/v1/auth/otp/verify', ['mobile' => '9123456780', 'code' => $code])->assertStatus(422);
});

it('throws a code away after five wrong tries, so guessing cannot win', function () {
    $browser = $this->browser(self::HOST_CHENNAI);
    $browser->post('/api/v1/auth/otp/request', ['mobile' => '9123456780']);
    $code = $this->notifier->lastCode(RAMESH);
    $wrong = $code === '000000' ? '111111' : '000000';

    foreach (range(1, 4) as $try) {
        $browser->post('/api/v1/auth/otp/verify', ['mobile' => '9123456780', 'code' => $wrong])->assertStatus(422);
    }
    // The fifth wrong try also locks the number.
    $browser->post('/api/v1/auth/otp/verify', ['mobile' => '9123456780', 'code' => $wrong])->assertStatus(429);

    $this->travel(16)->minutes();
    $browser->post('/api/v1/auth/otp/verify', ['mobile' => '9123456780', 'code' => $code])->assertStatus(422);
});

it('makes people wait thirty seconds before asking again', function () {
    $browser = $this->browser(self::HOST_CHENNAI);

    $browser->post('/api/v1/auth/otp/request', ['mobile' => '9123456780'])->assertOk();
    $browser->post('/api/v1/auth/otp/request', ['mobile' => '9123456780'])->assertStatus(429);

    $this->travel(31)->seconds();
    $browser->post('/api/v1/auth/otp/request', ['mobile' => '9123456780'])->assertOk();

    expect($this->notifier->codes[RAMESH])->toHaveCount(2);
});

it('sends at most five codes an hour to one number', function () {
    $browser = $this->browser(self::HOST_CHENNAI);

    foreach (range(1, 5) as $try) {
        $browser->post('/api/v1/auth/otp/request', ['mobile' => '9123456780'])->assertOk();
        $this->travel(31)->seconds();
    }

    $browser->post('/api/v1/auth/otp/request', ['mobile' => '9123456780'])->assertStatus(429);
    expect($this->notifier->codes[RAMESH])->toHaveCount(5);
});

it('limits one network to twenty requests an hour, registered numbers or not', function () {
    $browser = $this->browser(self::HOST_CHENNAI, '203.0.113.7');

    foreach (range(1, 20) as $n) {
        $browser->post('/api/v1/auth/otp/request', ['mobile' => sprintf('70000%05d', $n)])->assertOk();
    }

    $browser->post('/api/v1/auth/otp/request', ['mobile' => '7000099999'])->assertStatus(429);
});

it('stops sending for a school once its daily cap is reached', function () {
    config(['identity.otp.per_tenant_per_day' => 1]);
    $second = $this->makeUser('Kavitha Subramanian', '9000000002', password: null);
    $this->grant($second, MemberType::Guardian, school: $this->chennai);

    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/otp/request', ['mobile' => '9123456780'])->assertOk();
    $this->browser(self::HOST_CHENNAI, '10.1.1.1')->post('/api/v1/auth/otp/request', ['mobile' => '9000000002'])->assertOk();

    expect(array_keys($this->notifier->codes))->toBe([RAMESH]);
});

it('rejects a number that is not an Indian mobile number', function () {
    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/otp/request', ['mobile' => '12345'])->assertStatus(422)->assertJsonValidationErrors('mobile');
});

it('stores the code only as a hash', function () {
    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/otp/request', ['mobile' => '9123456780']);
    $code = $this->notifier->lastCode(RAMESH);

    $stored = cache()->get('identity:otp:'.hash('sha256', RAMESH));

    expect($stored['hash'])->toBe(hash('sha256', $code));
    expect(json_encode($stored))->not->toContain($code);
});
