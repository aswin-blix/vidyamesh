<?php

use App\Platform\Identity\Enums\MemberType;

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);

    foreach ([['Anitha Krishnan', '9840022201'], ['Senthil Kumar', '9840022202'], ['Zaheer Basha', '9840022203'], ['Ravi 100%_Sure', '9840022204']] as [$name, $mobile]) {
        $this->grant($this->makeUser($name, $mobile), MemberType::Staff, school: $this->chennai);
    }
});

it('sorts people by name in either direction', function () {
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    expect($browser->get('/api/v1/access/members')->assertOk()->json('data.*.name'))
        ->toBe(['Anitha Krishnan', 'Priya Raghavan', 'Ravi 100%_Sure', 'Senthil Kumar', 'Zaheer Basha']);

    expect($browser->get('/api/v1/access/members?sort=-name')->json('data.0.name'))->toBe('Zaheer Basha');
});

it('finds people by part of their name, ignoring case', function () {
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    expect($browser->get('/api/v1/access/members?search=KUMAR')->json('data.*.name'))->toBe(['Senthil Kumar']);
});

it('treats % and _ in a search as ordinary characters', function () {
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    expect($browser->get('/api/v1/access/members?search=%25')->json('data.*.name'))->toBe(['Ravi 100%_Sure']);
    expect($browser->get('/api/v1/access/members?search=_')->json('data.*.name'))->toBe(['Ravi 100%_Sure']);
});

it('pages the list and reports the total', function () {
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')
        ->get('/api/v1/access/members?per_page=25')
        ->assertOk()
        ->assertJsonPath('meta.total', 5)
        ->assertJsonPath('meta.per_page', 25);
});

it('refuses an unknown sort or page size', function () {
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $browser->get('/api/v1/access/members?sort=mobile')->assertStatus(422);
    $browser->get('/api/v1/access/members?per_page=1000')->assertStatus(422);
});

it('never finds people of another school', function () {
    $this->grant($this->makeUser('Kumaravel Pandian', '9840022299'), MemberType::Staff, school: $this->madurai);

    expect($this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')->get('/api/v1/access/members?search=kumar')->json('data.*.name'))
        ->toBe(['Senthil Kumar']);
});
