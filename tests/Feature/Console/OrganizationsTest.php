<?php

use App\Platform\Audit\Models\AuditLog;
use App\Platform\Console\Actions\AssignRoles;
use App\Platform\Console\Domains\DnsLookup;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeDns;

beforeEach(function () {
    $this->seedPeople();
    $this->dns = new FakeDns;
    app()->instance(DnsLookup::class, $this->dns);
    $this->plan = $this->makePlan('standard', ['schools' => ['limit' => 3], 'custom_domains' => ['enabled' => true]]);
});

function newOrganization(array $overrides = []): array
{
    return array_replace_recursive([
        'name' => 'Kalaimagal Educational Trust',
        'slug' => 'kalaimagal-trust',
        'type' => 'trust',
        'billing_name' => 'Kalaimagal Educational Trust',
        'billing_gstin' => '33AABTK1234F1Z5',
        'billing_address' => '22, Anna Salai, Tiruchirappalli 620001',
        'plan' => test()->plan->ulid,
        'school' => ['name' => 'Kalaimagal Vidyalaya', 'slug' => 'kalaimagal-trichy', 'affiliation_no' => 'TN/MAT/2011/045', 'udise_code' => '33180400512'],
    ], $overrides);
}

it('lists every organization across the platform, with search and status', function () {
    $meena = $this->signInToConsole($this->meena, ['platform_support']);

    $meena->get('/api/v1/platform/organizations')->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.slug', 'bharathi-society')
        ->assertJsonPath('data.1', fn ($org) => $org['slug'] === 'sri-vidya-trust' && $org['schools'] === 2 && $org['status'] === 'active');

    $meena->get('/api/v1/platform/organizations?search=madurai')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.slug', 'sri-vidya-trust');
    $meena->get('/api/v1/platform/organizations?search=100%25')->assertJsonPath('meta.total', 0);
    $meena->get('/api/v1/platform/organizations?status=suspended')->assertJsonPath('meta.total', 0);

    $id = DB::connection('owner')->table('organizations')->where('slug', 'sri-vidya-trust')->value('ulid');
    $meena->get("/api/v1/platform/organizations/{$id}")->assertOk()
        ->assertJsonPath('data.hosts', [])
        ->assertJsonPath('data.school_list.0.domains.0', fn ($d) => $d['host'] === 'sri-vidya-chennai.vidyamesh.localhost' && $d['primary'] === true && $d['cname_target'] === null);

    // Support may look but not change.
    $meena->post('/api/v1/platform/organizations', newOrganization())->assertForbidden();
});

it('creates an organization with its first school, roles and addresses, and logs it', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);

    $meena->post('/api/v1/platform/organizations', newOrganization(['slug' => 'sri-vidya-chennai']))->assertStatus(422)->assertJsonValidationErrors(['slug' => 'This address is already in use.']);
    $meena->post('/api/v1/platform/organizations', newOrganization(['slug' => 'admin']))->assertStatus(422)->assertJsonValidationErrors('slug');
    $meena->post('/api/v1/platform/organizations', newOrganization(['billing_gstin' => '1234', 'school' => ['udise_code' => '123']]))
        ->assertStatus(422)->assertJsonValidationErrors(['billing_gstin', 'school.udise_code']);
    $meena->post('/api/v1/platform/organizations', newOrganization(['school' => ['slug' => 'bharathi-society']]))->assertStatus(422)->assertJsonValidationErrors('school.slug');
    expect(DB::connection('owner')->table('organizations')->where('slug', 'kalaimagal-trust')->exists())->toBeFalse();

    $created = $meena->post('/api/v1/platform/organizations', newOrganization())->assertCreated()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.hosts', ['kalaimagal-trust.vidyamesh.localhost'])
        ->assertJsonPath('data.school_list.0.status', 'setup')
        ->assertJsonPath('data.school_list.0.domains.0.host', 'kalaimagal-trichy.vidyamesh.localhost')
        ->json('data');

    // The school's address works at once, and its default roles are there.
    $this->browser('kalaimagal-trichy.vidyamesh.localhost')->get('/api/v1/workspace')->assertOk()->assertJsonPath('data.school.name', 'Kalaimagal Vidyalaya');
    $school = DB::connection('owner')->table('schools')->where('slug', 'kalaimagal-trichy')->first();
    expect(DB::connection('owner')->table('roles')->where('school_id', $school->id)->count())->toBeGreaterThan(10)
        ->and(AuditLog::on('owner')->where('event', 'organization.created')->value('subject_label'))->toBe('Kalaimagal Educational Trust');

    // A second school, then corrections.
    $meena->post("/api/v1/platform/organizations/{$created['id']}/schools", ['name' => 'Kalaimagal Vidyalaya, Thanjavur', 'slug' => 'kalaimagal-thanjavur'])->assertCreated();
    $meena->put("/api/v1/platform/schools/{$created['school_list'][0]['id']}", ['name' => 'Kalaimagal Vidyalaya, Tiruchirappalli', 'udise_code' => '33180400512'])->assertOk()
        ->assertJsonPath('data.name', 'Kalaimagal Vidyalaya, Tiruchirappalli');
    $meena->put("/api/v1/platform/organizations/{$created['id']}", ['name' => 'Kalaimagal Educational and Charitable Trust', 'type' => 'trust'])->assertOk()
        ->assertJsonPath('data.schools', 2);

    $updated = AuditLog::on('owner')->where('event', 'school.updated')->first();
    expect($updated->old_values)->toBe(['name' => 'Kalaimagal Vidyalaya'])->and($updated->organization_id)->toBeNull();
});

it('suspends an organization with a reason, which makes its schools read-only', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    $id = DB::connection('owner')->table('organizations')->where('slug', 'sri-vidya-trust')->value('ulid');

    $meena->post("/api/v1/platform/organizations/{$id}/status", ['status' => 'suspended'])->assertStatus(422)->assertJsonValidationErrors('reason');
    $meena->post("/api/v1/platform/organizations/{$id}/status", ['status' => 'deleted', 'reason' => 'x'])->assertStatus(422)->assertJsonValidationErrors('status');
    $meena->post("/api/v1/platform/organizations/{$id}/status", ['status' => 'suspended', 'reason' => 'Subscription unpaid after the grace period'])->assertOk()
        ->assertJsonPath('data.status', 'suspended');

    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->get('/api/v1/me')->assertOk();
    $priya->put('/api/v1/messaging/templates/approvals.waiting/in_app/en', ['body' => 'x'])->assertForbidden();

    $entry = AuditLog::on('owner')->where('event', 'organization.status_changed')->first();
    expect($entry->reason)->toBe('Subscription unpaid after the grace period')
        ->and($entry->old_values)->toBe(['status' => 'active'])->and($entry->new_values)->toBe(['status' => 'suspended']);
});

it('adds a school\'s own domain, verifies it from DNS, and makes it the main address', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    $school = DB::connection('owner')->table('schools')->where('slug', 'sri-vidya-chennai')->value('ulid');

    $meena->post("/api/v1/platform/schools/{$school}/domains", ['host' => 'not a domain'])->assertStatus(422);
    $meena->post("/api/v1/platform/schools/{$school}/domains", ['host' => 'x.vidyamesh.localhost'])->assertStatus(422)->assertJsonValidationErrors('host');
    $added = $meena->post("/api/v1/platform/schools/{$school}/domains", ['host' => 'ERP.SriVidya.edu.in'])->assertCreated()
        ->assertJsonPath('data.host', 'erp.srividya.edu.in')
        ->assertJsonPath('data.verified_at', null)
        ->assertJsonPath('data.cname_target', 'domains.vidyamesh.localhost')
        ->assertJsonPath('data.txt_name', '_vidyamesh.erp.srividya.edu.in')
        ->json('data');
    $meena->post("/api/v1/platform/schools/{$school}/domains", ['host' => 'erp.srividya.edu.in'])->assertStatus(422);

    // Not verified yet: the address does not open the school, and it cannot be the main one.
    $this->browser('erp.srividya.edu.in')->get('/api/v1/workspace')->assertNotFound();
    $meena->post('/api/v1/platform/domains/erp.srividya.edu.in/verify')->assertOk()->assertJsonPath('meta.verified', false);
    $meena->post('/api/v1/platform/domains/erp.srividya.edu.in/primary')->assertStatus(422);

    // A TXT record with the wrong token proves nothing; the right one does.
    $this->dns->texts['_vidyamesh.erp.srividya.edu.in'] = ['someone-else'];
    $meena->post('/api/v1/platform/domains/erp.srividya.edu.in/verify')->assertJsonPath('meta.verified', false);
    $this->dns->texts['_vidyamesh.erp.srividya.edu.in'] = [$added['txt_value']];
    $meena->post('/api/v1/platform/domains/erp.srividya.edu.in/verify')->assertJsonPath('meta.verified', true)->assertJsonPath('data.txt_value', null);

    $this->browser('erp.srividya.edu.in')->get('/api/v1/workspace')->assertOk()->assertJsonPath('data.school.name', 'Sri Vidya Matriculation School, Chennai');

    $meena->post('/api/v1/platform/domains/erp.srividya.edu.in/primary')->assertOk()->assertJsonPath('data.primary', true);
    expect(DB::connection('owner')->table('domains')->where('host', 'sri-vidya-chennai.vidyamesh.localhost')->value('is_primary'))->toBeFalse();
    $meena->delete('/api/v1/platform/domains/erp.srividya.edu.in')->assertStatus(422);
    $meena->delete('/api/v1/platform/domains/sri-vidya-chennai.vidyamesh.localhost')->assertStatus(422);

    // A CNAME to the platform also proves control; a removed domain stops working.
    $meena->post("/api/v1/platform/schools/{$school}/domains", ['host' => 'school.srividya.in'])->assertCreated();
    $this->dns->cnames['school.srividya.in'] = ['domains.vidyamesh.localhost'];
    $meena->post('/api/v1/platform/domains/school.srividya.in/verify')->assertJsonPath('meta.verified', true);
    $this->browser('school.srividya.in')->get('/api/v1/workspace')->assertOk();
    $meena->delete('/api/v1/platform/domains/school.srividya.in')->assertNoContent();
    $this->browser('school.srividya.in')->get('/api/v1/workspace')->assertNotFound();

    expect(AuditLog::on('owner')->where('subject_type', 'domain')->orderBy('id')->pluck('event')->all())
        ->toBe(['domain.added', 'domain.verified', 'domain.made_primary', 'domain.added', 'domain.verified', 'domain.removed']);
});

it('keeps the console to platform staff with two-step sign-in', function () {
    // School staff on their own address, and on the admin address.
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')->get('/api/v1/platform/organizations')->assertForbidden();
    $this->browser(self::HOST_ADMIN)->post('/api/v1/auth/login', ['login' => 'priya@srividya.example', 'password' => self::PASSWORD]);
    $this->browser(self::HOST_ADMIN)->get('/api/v1/platform/organizations')->assertUnauthorized();

    // Platform staff without two-step sign-in.
    app(AssignRoles::class)->handle($this->membershipOf($this->meena), ['super_admin']);
    $this->signIn(self::HOST_ADMIN, 'meena@vidyamesh.example')->get('/api/v1/platform/organizations')->assertForbidden();

    // A platform person with no console role.
    $vijay = $this->makeUser('Vijay Anand', email: 'vijay@vidyamesh.example');
    $this->grant($vijay, MemberType::Platform);
    $this->signInToConsole($vijay, [])->get('/api/v1/platform/organizations')->assertForbidden();
});
