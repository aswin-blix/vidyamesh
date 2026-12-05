<?php

/*
| The tenant comes from the request host, and nothing set during one request
| is left behind for the next.
*/

use App\Platform\Console\Actions\ChangeOrganizationStatus;
use App\Platform\Tenancy\DomainResolver;
use App\Platform\Tenancy\Enums\DomainKind;
use App\Platform\Tenancy\Enums\OrganizationStatus;
use App\Platform\Tenancy\Exceptions\SlugNotAllowed;
use App\Platform\Tenancy\Models\Domain;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->trustA = $this->makeOrganization('sri-vidya-trust');
    $this->schoolA1 = $this->makeSchool($this->trustA, 'sri-vidya-chennai', 'Sri Vidya Matriculation School, Chennai');
    $this->schoolA2 = $this->makeSchool($this->trustA, 'sri-vidya-madurai', 'Sri Vidya Matriculation School, Madurai');
    $this->trustB = $this->makeOrganization('bharathi-society', 'Bharathi Educational Society');
    $this->schoolB1 = $this->makeSchool($this->trustB, 'bharathi-coimbatore', 'Bharathi Vidyalaya');
});

$url = fn (string $host, string $path = '/api/v1/workspace') => "http://{$host}{$path}";

it('resolves each school from its own address', function () use ($url) {
    $this->getJson($url('sri-vidya-chennai.vidyamesh.localhost'))
        ->assertOk()
        ->assertJsonPath('data.scope', 'school')
        ->assertJsonPath('data.school.id', $this->schoolA1->ulid)
        ->assertJsonPath('data.school.name', 'Sri Vidya Matriculation School, Chennai')
        ->assertJsonPath('data.organization.name', 'Sri Vidya Educational Trust');

    $this->getJson($url('bharathi-coimbatore.vidyamesh.localhost'))
        ->assertOk()
        ->assertJsonPath('data.school.id', $this->schoolB1->ulid)
        ->assertJsonPath('data.organization.name', 'Bharathi Educational Society');
});

it('never exposes internal numeric IDs', function () use ($url) {
    $data = $this->getJson($url('sri-vidya-chennai.vidyamesh.localhost'))->json('data');

    expect($data['school']['id'])->toBeString()->toHaveLength(26);
    expect(json_encode($data))->not->toContain('organization_id');
});

it('leaves no tenant context behind after a request', function () use ($url) {
    $this->getJson($url('sri-vidya-chennai.vidyamesh.localhost'))->assertOk();

    expect(app(Tenancy::class)->current())->toBeNull();
    expect($this->sessionSettings())->toBe(['scope' => '', 'organization_id' => '', 'school_id' => '', 'user_id' => '']);
});

it('leaves no tenant context behind when the request fails', function () use ($url) {
    Route::middleware(['api', 'tenant'])->get('/api/v1/test-crash', fn () => throw new RuntimeException('boom'));

    $this->getJson($url('sri-vidya-chennai.vidyamesh.localhost', '/api/v1/test-crash'))->assertStatus(500);

    expect(app(Tenancy::class)->current())->toBeNull();
    expect($this->sessionSettings()['organization_id'])->toBe('');
});

it('ignores a tenant ID sent by the client', function () use ($url) {
    $response = $this->getJson(
        $url('sri-vidya-chennai.vidyamesh.localhost', '/api/v1/workspace?school_id='.$this->schoolB1->id.'&organization_id='.$this->trustB->id),
        ['X-Organization' => (string) $this->trustB->id],
    );

    $response->assertOk()->assertJsonPath('data.school.id', $this->schoolA1->ulid);
});

it('answers 404 for an unknown address', function () use ($url) {
    $this->getJson($url('no-such-school.vidyamesh.localhost'))->assertNotFound();
    $this->getJson($url('evil.example.com'))->assertNotFound();
    $this->getJson($url('localhost'))->assertNotFound();
});

it('opens the organization view on the organization address', function () use ($url) {
    $this->addOrganizationHost($this->trustA);

    $this->getJson($url('sri-vidya-trust.vidyamesh.localhost'))
        ->assertOk()
        ->assertJsonPath('data.scope', 'organization')
        ->assertJsonPath('data.organization.id', $this->trustA->ulid)
        ->assertJsonPath('data.school', null);
});

it('opens platform scope on the admin address', function () use ($url) {
    $this->getJson($url('admin.vidyamesh.localhost'))
        ->assertOk()
        ->assertJsonPath('data.scope', 'platform')
        ->assertJsonPath('data.organization', null);
});

it('does not serve a custom domain until it is verified', function () use ($url) {
    $domain = Domain::on('platform')->create([
        'host' => 'www.srividyaschool.example',
        'organization_id' => $this->trustA->id,
        'school_id' => $this->schoolA1->id,
        'kind' => DomainKind::Custom,
        'verification_token' => 'abc',
    ]);

    $this->getJson($url('www.srividyaschool.example'))->assertNotFound();

    $domain->forceFill(['verified_at' => now()])->save();
    app(DomainResolver::class)->forget('www.srividyaschool.example');

    $this->getJson($url('www.srividyaschool.example'))->assertOk()->assertJsonPath('data.school.id', $this->schoolA1->ulid);
});

it('makes a suspended organization read-only at once, for all of its schools and only them', function () use ($url) {
    Route::middleware(['api', 'tenant'])->post('/api/v1/test-write', fn () => ['saved' => true]);
    Route::middleware(['api', 'tenant'])->post('/api/v1/test-sign-in', ['allow_when_read_only' => true, fn () => ['ok' => true]]);

    $this->postJson($url('sri-vidya-chennai.vidyamesh.localhost', '/api/v1/test-write'))->assertOk();

    app(ChangeOrganizationStatus::class)->handle($this->trustA, OrganizationStatus::Suspended);

    $this->postJson($url('sri-vidya-chennai.vidyamesh.localhost', '/api/v1/test-write'))->assertForbidden();
    $this->postJson($url('sri-vidya-madurai.vidyamesh.localhost', '/api/v1/test-write'))->assertForbidden();
    $this->getJson($url('sri-vidya-chennai.vidyamesh.localhost'))->assertOk();
    $this->postJson($url('sri-vidya-chennai.vidyamesh.localhost', '/api/v1/test-sign-in'))->assertOk();
    $this->postJson($url('bharathi-coimbatore.vidyamesh.localhost', '/api/v1/test-write'))->assertOk();
});

it('hides a deleted or not-yet-approved organization completely', function () use ($url) {
    app(ChangeOrganizationStatus::class)->handle($this->trustA, OrganizationStatus::Deleted);
    $this->getJson($url('sri-vidya-chennai.vidyamesh.localhost'))->assertNotFound();

    app(ChangeOrganizationStatus::class)->handle($this->trustB, OrganizationStatus::Pending);
    $this->getJson($url('bharathi-coimbatore.vidyamesh.localhost'))->assertNotFound();
});

it('refuses reserved, malformed, and taken addresses', function () {
    expect(fn () => $this->makeSchool($this->trustA, 'admin'))->toThrow(SlugNotAllowed::class);
    expect(fn () => $this->makeSchool($this->trustA, 'api'))->toThrow(SlugNotAllowed::class);
    expect(fn () => $this->makeSchool($this->trustA, 'Bad_Slug'))->toThrow(SlugNotAllowed::class);
    expect(fn () => $this->makeSchool($this->trustA, 'a'))->toThrow(SlugNotAllowed::class);
    expect(fn () => $this->makeSchool($this->trustB, 'sri-vidya-chennai'))->toThrow(SlugNotAllowed::class);
    // A school may not take another organization's address.
    expect(fn () => $this->makeSchool($this->trustB, 'sri-vidya-trust'))->toThrow(SlugNotAllowed::class);
    expect(fn () => $this->makeOrganization('bharathi-coimbatore'))->toThrow(SlugNotAllowed::class);
});

it('keeps the health check outside any tenant', function () use ($url) {
    $this->getJson($url('no-such-school.vidyamesh.localhost', '/api/v1/health'))->assertOk();
});
