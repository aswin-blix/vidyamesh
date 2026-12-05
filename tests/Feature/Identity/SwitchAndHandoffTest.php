<?php

use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Models\Membership;

beforeEach(function () {
    $this->seedPeople();
    // Priya also teaches at Madurai, and is a parent at Chennai.
    $this->priyaMadurai = $this->grant($this->priya, MemberType::Staff, school: $this->madurai);
    $this->priyaParent = $this->grant($this->priya, MemberType::Guardian, school: $this->chennai);
});

function handoffToken(string $url): string
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return $query['token'];
}

it('moves to another school\'s address with a single-use ticket', function () {
    $chennai = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $url = $chennai->post('/api/v1/auth/handoff', ['membership' => $this->priyaMadurai->ulid])->assertOk()->json('url');
    expect($url)->toStartWith('http://'.self::HOST_MADURAI.'/auth/handoff?token=');

    $madurai = $this->browser(self::HOST_MADURAI);
    $madurai->post('/api/v1/auth/handoff/redeem', ['token' => handoffToken($url)])
        ->assertOk()
        ->assertJsonPath('data.name', 'Priya Raghavan');

    $madurai->get('/api/v1/me')->assertOk()->assertJsonPath('data.active_membership', $this->priyaMadurai->ulid);

    // Used once.
    $this->browser(self::HOST_MADURAI)->post('/api/v1/auth/handoff/redeem', ['token' => handoffToken($url)])->assertStatus(422);
});

it('accepts a ticket only at its own address, from the same network, within thirty seconds', function () {
    $chennai = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ticket = fn () => handoffToken($chennai->post('/api/v1/auth/handoff', ['membership' => $this->priyaMadurai->ulid])->json('url'));

    $this->browser(self::HOST_COIMBATORE)->post('/api/v1/auth/handoff/redeem', ['token' => $ticket()])->assertStatus(422);
    $this->browser(self::HOST_MADURAI, '192.0.2.50')->post('/api/v1/auth/handoff/redeem', ['token' => $ticket()])->assertStatus(422);

    $late = $ticket();
    $this->travel(31)->seconds();
    $this->browser(self::HOST_MADURAI)->post('/api/v1/auth/handoff/redeem', ['token' => $late])->assertStatus(422);
});

it('refuses a handoff to a school the person does not belong to', function () {
    $arunMembership = Membership::on('platform')->where('user_id', $this->arun->id)->first();

    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')
        ->post('/api/v1/auth/handoff', ['membership' => $arunMembership->ulid])
        ->assertStatus(422);
});

it('refuses a ticket once the membership has ended', function () {
    $chennai = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $token = handoffToken($chennai->post('/api/v1/auth/handoff', ['membership' => $this->priyaMadurai->ulid])->json('url'));

    Membership::on('platform')->whereKey($this->priyaMadurai->id)->update(['status' => 'ended']);

    $this->browser(self::HOST_MADURAI)->post('/api/v1/auth/handoff/redeem', ['token' => $token])->assertStatus(422);
});

it('switches between two roles on the same address', function () {
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $browser->post('/api/v1/auth/switch', ['membership' => $this->priyaParent->ulid])
        ->assertOk()
        ->assertJsonPath('data.active_membership', $this->priyaParent->ulid);

    $browser->get('/api/v1/me')->assertJsonPath('data.active_membership', $this->priyaParent->ulid);

    // A membership elsewhere cannot be switched to here; that needs a handoff.
    $browser->post('/api/v1/auth/switch', ['membership' => $this->priyaMadurai->ulid])->assertStatus(422);
});

it('loses access to a school at once when the membership ends', function () {
    $browser = $this->signIn(self::HOST_MADURAI, 'priya@srividya.example');
    $browser->get('/api/v1/me')->assertOk();

    Membership::on('platform')->whereKey($this->priyaMadurai->id)->update(['status' => 'suspended']);

    $browser->get('/api/v1/me')->assertForbidden();
});
