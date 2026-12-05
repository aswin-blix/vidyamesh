<?php

use Illuminate\Support\Facades\DB;

it('reports ok when the database and Redis respond', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks.database', 'ok')
        ->assertJsonPath('checks.redis', 'ok');
});

it('reports degraded with status 503 when the database is unreachable', function () {
    config(['database.connections.tenant.port' => 1]);
    DB::purge('tenant');

    $this->getJson('/api/v1/health')
        ->assertStatus(503)
        ->assertJsonPath('status', 'degraded')
        ->assertJsonPath('checks.database', 'failed');
});

it('serves the web app shell on any non-API address', function () {
    $this->withoutVite();

    $this->get('/')->assertOk()->assertSee('id="app"', false);
    $this->get('/students/list')->assertOk()->assertSee('id="app"', false);
});

it('answers unknown API addresses with JSON, not the web app', function () {
    $this->getJson('/api/v1/does-not-exist')->assertNotFound();
    $this->get('/api/unknown')->assertNotFound();
});
