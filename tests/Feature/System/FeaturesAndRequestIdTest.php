<?php

use Illuminate\Support\Facades\Log;

it('tells the screen which features are on', function () {
    $this->seedPeople();

    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')
        ->get('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.features.notifications', true)
        ->assertJsonPath('data.features.search', false)
        ->assertJsonPath('data.features.gallery', false);
});

it('keeps every unfinished feature off by default, and finished ones on', function () {
    expect(require base_path('config/features.php'))
        ->notifications->toBeTrue()
        ->search->toBeFalse()
        ->approvals->toBeFalse()
        ->custom_fields->toBeFalse()
        ->modules->toBeFalse()
        ->academic_year->toBeFalse();
});

it('returns the request ID the screen sent', function () {
    $this->getJson('/api/v1/health', ['X-Request-Id' => '0b6f2c1e-6a4d-4f0e-9a51-2d7c3b8e9f10'])
        ->assertHeader('X-Request-Id', '0b6f2c1e-6a4d-4f0e-9a51-2d7c3b8e9f10');
});

it('makes up a request ID when none is sent, or when the one sent is not an ID', function () {
    $made = $this->getJson('/api/v1/health')->headers->get('X-Request-Id');
    expect($made)->toMatch('/\A[0-9a-f-]{36}\z/');

    $replaced = $this->getJson('/api/v1/health', ['X-Request-Id' => "abc\nInjected: yes"])->headers->get('X-Request-Id');
    expect($replaced)->toMatch('/\A[0-9a-f-]{36}\z/');
});

it('puts the request ID in the log context', function () {
    $seen = null;
    Log::listen(function ($event) use (&$seen) {
        $seen = $event->context['request_id'] ?? null;
    });

    $this->getJson('/api/v1/health', ['X-Request-Id' => 'trace-1234-abcd']);
    Log::info('after the request');

    expect($seen)->toBe('trace-1234-abcd');
});
