<?php

use App\Platform\Access\PermissionResolver;
use App\Platform\Audit\Models\AuditLog;
use App\Platform\Console\Actions\AssignRoles;
use App\Platform\Console\Domains\DnsLookup;
use App\Platform\Files\FileCategories;
use App\Platform\Files\FileCategory;
use App\Platform\Identity\Models\Membership;
use App\Platform\Plans\Entitlements;
use App\Platform\Plans\Models\Plan;
use App\Platform\Plans\Models\Subscription;
use App\Platform\Tenancy\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeDns;

/*
| Plans, features and subscriptions (decision 73).
*/

beforeEach(function () {
    $this->seedPeople();
    app()->instance(DnsLookup::class, new FakeDns);
    // 10:00 in India on 1 June 2027.
    $this->travelTo(CarbonImmutable::parse('2027-06-01 10:00', 'Asia/Kolkata'));
});

function planPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'code' => 'growth',
        'name' => 'Growth (sample)',
        'description' => 'For a trust with a few campuses.',
        'billing_unit' => 'per_student_year',
        'price' => '520.00',
        'trial_days' => 21,
        'is_sample' => true,
        'is_active' => true,
        'features' => [
            'schools' => ['limit' => 3],
            'storage_gb' => ['limit' => 50],
            'custom_domains' => ['enabled' => true],
            'whatsapp' => ['enabled' => true],
            'voice' => ['enabled' => false],
        ],
    ], $overrides);
}

/** Takes the person's platform roles away and gives them this one. */
function switchConsoleRole(Membership $membership, string $role): void
{
    DB::connection('owner')->table('role_assignments')->where('membership_id', $membership->id)->delete();
    app(AssignRoles::class)->handle($membership, [$role]);
    // The test client shares one application between requests; a real request starts afresh.
    app()->forgetInstance(PermissionResolver::class);
}

function orgId(Organization $organization): string
{
    return $organization->ulid;
}

function organizationStatus(Organization $organization): string
{
    return (string) DB::connection('owner')->table('organizations')->where('id', $organization->id)->value('status');
}

it('lists plans with the feature catalogue; support and finance may look but not change them', function () {
    $this->makePlan('basic', ['schools' => ['limit' => 1]], '300.00');
    $support = $this->signInToConsole($this->meena, ['platform_support']);

    $support->get('/api/v1/platform/plans')->assertOk()
        ->assertJsonPath('data.0.code', 'basic')
        ->assertJsonPath('data.0.price', '300.00')
        ->assertJsonPath('data.0.features.schools', 1)
        ->assertJsonPath('data.0.features.storage_gb', 10)
        ->assertJsonPath('data.0.features.whatsapp', false)
        ->assertJsonPath('meta.features', fn ($features) => collect($features)->pluck('key')->sort()->values()->all() === ['custom_domains', 'schools', 'storage_gb', 'voice', 'whatsapp']);

    $support->post('/api/v1/platform/plans', planPayload())->assertForbidden();

    // The same person with another role; permissions are read on every request.
    switchConsoleRole($this->membershipOf($this->meena), 'platform_finance');
    $support->post('/api/v1/platform/plans', planPayload())->assertForbidden();
});

it('creates and changes a plan with its features, and logs each change', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);

    $meena->post('/api/v1/platform/plans', planPayload(['code' => 'Growth Plan', 'price' => '520.505']))
        ->assertStatus(422)->assertJsonValidationErrors(['code', 'price']);
    $meena->post('/api/v1/platform/plans', planPayload(['features' => ['sms_bundle' => ['enabled' => true]]]))
        ->assertStatus(422)->assertJsonValidationErrors('features');

    $id = $meena->post('/api/v1/platform/plans', planPayload())->assertCreated()
        ->assertJsonPath('data.features.schools', 3)
        ->assertJsonPath('data.features.custom_domains', true)
        ->assertJsonPath('data.features.voice', false)
        ->json('data.id');
    $meena->post('/api/v1/platform/plans', planPayload())->assertStatus(422)->assertJsonValidationErrors('code');

    // No limit is written as null.
    $meena->put("/api/v1/platform/plans/{$id}", planPayload(['price' => '560.00', 'features' => ['storage_gb' => ['limit' => null]]]))->assertOk()
        ->assertJsonPath('data.price', '560.00')
        ->assertJsonPath('data.features.storage_gb', null)
        ->assertJsonPath('data.code', 'growth');

    $log = AuditLog::on('platform')->where('event', 'plan.updated')->sole();
    expect($log->old_values)->toBe(['price' => '520.00', 'feature.storage_gb' => 50])
        ->and($log->new_values)->toBe(['price' => '560.00', 'feature.storage_gb' => null]);
    expect(AuditLog::on('platform')->where('event', 'plan.created')->count())->toBe(1);
});

it('deletes a plan only while nobody has used it', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    $unused = $this->makePlan('unused');
    $used = $this->makePlan('used');
    $this->subscribe($this->trustB, $used);

    $meena->delete("/api/v1/platform/plans/{$used->ulid}")->assertStatus(422)->assertJsonValidationErrors(['plan' => 'Organizations have used this plan, so it cannot be deleted. Retire it instead.']);
    $meena->delete("/api/v1/platform/plans/{$unused->ulid}")->assertNoContent();

    expect(Plan::on('platform')->pluck('code')->all())->toBe(['used']);
    expect(AuditLog::on('platform')->where('event', 'plan.deleted')->value('subject_label'))->toBe('Unused (sample)');
});

it('gives every new organization a trial of the chosen plan', function () {
    $plan = $this->makePlan('standard');
    $retired = $this->makePlan('old', active: false);
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    $organization = [
        'name' => 'Kalaimagal Educational Trust', 'slug' => 'kalaimagal-trust', 'type' => 'trust',
        'school' => ['name' => 'Kalaimagal Vidyalaya', 'slug' => 'kalaimagal-trichy'],
    ];

    $meena->post('/api/v1/platform/organizations', [...$organization, 'plan' => $retired->ulid])->assertStatus(422)->assertJsonValidationErrors('plan');
    $id = $meena->post('/api/v1/platform/organizations', [...$organization, 'plan' => $plan->ulid])->assertCreated()
        ->assertJsonPath('data.subscription', ['plan' => 'Standard (sample)', 'status' => 'trial'])
        ->json('data.id');

    $meena->get("/api/v1/platform/organizations/{$id}/subscription")->assertOk()
        ->assertJsonPath('data.managed', true)
        ->assertJsonPath('data.subscription.status', 'trial')
        ->assertJsonPath('data.subscription.starts_on', '2027-06-01')
        ->assertJsonPath('data.subscription.trial_ends_on', '2027-07-01')
        ->assertJsonPath('data.subscription.price', '450.00');

    $meena->get('/api/v1/platform/organizations?search=kalaimagal')->assertJsonPath('data.0.subscription.status', 'trial');
    // Organizations made by code before plans existed say so.
    $meena->get('/api/v1/platform/organizations?search=bharathi')->assertJsonPath('data.0.subscription', null);
});

it('starts, changes, renews and cancels a subscription, each with a reason in the log', function () {
    $standard = $this->makePlan('standard');
    $premium = $this->makePlan('premium', price: '700.00');
    $finance = $this->signInToConsole($this->meena, ['platform_finance']);
    $id = orgId($this->trustA);

    $finance->post("/api/v1/platform/organizations/{$id}/subscription", ['plan' => $standard->ulid, 'mode' => 'paid', 'reason' => 'Signed order'])
        ->assertStatus(422)->assertJsonValidationErrors('ends_on');
    $finance->post("/api/v1/platform/organizations/{$id}/subscription", ['plan' => $standard->ulid, 'mode' => 'paid', 'ends_on' => '2027-05-31', 'reason' => 'Signed order'])
        ->assertStatus(422)->assertJsonValidationErrors('ends_on');
    $finance->post("/api/v1/platform/organizations/{$id}/subscription", ['plan' => $standard->ulid, 'mode' => 'paid', 'ends_on' => '2028-05-31', 'price' => '420.00', 'reason' => 'Signed order SVT/2027/04'])
        ->assertCreated()
        ->assertJsonPath('data.subscription.status', 'active')
        ->assertJsonPath('data.subscription.ends_on', '2028-05-31')
        ->assertJsonPath('data.subscription.price', '420.00');
    $finance->post("/api/v1/platform/organizations/{$id}/subscription", ['plan' => $premium->ulid, 'mode' => 'trial', 'reason' => 'Again'])
        ->assertStatus(422)->assertJsonValidationErrors(['plan' => 'This organization already has a subscription. Change or renew it instead.']);

    // A paid subscription has no trial to lengthen.
    $finance->put("/api/v1/platform/organizations/{$id}/subscription", ['trial_ends_on' => '2027-07-15', 'reason' => 'Asked'])->assertStatus(422)->assertJsonValidationErrors('trial_ends_on');
    $finance->put("/api/v1/platform/organizations/{$id}/subscription", ['plan' => $premium->ulid])->assertStatus(422)->assertJsonValidationErrors('reason');
    $finance->put("/api/v1/platform/organizations/{$id}/subscription", ['plan' => $premium->ulid, 'reason' => 'Upgrade for a third campus'])->assertOk()
        ->assertJsonPath('data.subscription.plan.code', 'premium')
        ->assertJsonPath('data.subscription.price', '700.00');

    $finance->post("/api/v1/platform/organizations/{$id}/subscription/renew", ['ends_on' => '2028-05-31', 'reason' => 'Paid'])->assertStatus(422)->assertJsonValidationErrors('ends_on');
    $finance->post("/api/v1/platform/organizations/{$id}/subscription/renew", ['ends_on' => '2029-05-31', 'reason' => 'Invoice VM/2028/031 paid'])->assertOk()
        ->assertJsonPath('data.subscription.ends_on', '2029-05-31');

    $finance->post("/api/v1/platform/organizations/{$id}/subscription/cancel", ['reason' => 'Trust closed its schools'])->assertOk()
        ->assertJsonPath('data.subscription', null)
        ->assertJsonPath('data.history.0.status', 'cancelled')
        ->assertJsonPath('data.history.0.ended_on', '2027-06-01');
    expect(organizationStatus($this->trustA))->toBe('suspended');

    $events = AuditLog::on('platform')->where('subject_type', 'subscription')->orderBy('id')->get(['event', 'reason', 'old_values', 'new_values']);
    expect($events->pluck('event')->all())->toBe(['subscription.started', 'subscription.changed', 'subscription.renewed', 'subscription.cancelled'])
        ->and($events[1]->reason)->toBe('Upgrade for a third campus')
        ->and($events[1]->old_values)->toBe(['plan' => 'standard', 'price' => '420.00'])
        ->and($events[1]->new_values)->toBe(['plan' => 'premium', 'price' => '700.00'])
        ->and($events[2]->old_values)->toBe(['ends_on' => '2028-05-31']);
    expect(AuditLog::on('platform')->where('event', 'organization.status_changed')->value('reason'))->toBe('Trust closed its schools');

    // Support may look; only Super Admin and Finance change subscriptions.
    switchConsoleRole($this->membershipOf($this->meena), 'platform_support');
    $support = $finance;
    $support->get("/api/v1/platform/organizations/{$id}/subscription")->assertOk();
    $support->post("/api/v1/platform/organizations/{$id}/subscription", ['plan' => $standard->ulid, 'mode' => 'trial', 'reason' => 'x'])->assertForbidden();
});

it('moves an ended trial to grace, then to expired with the workspace read-only, and back on renewal', function () {
    $plan = $this->makePlan('standard');
    $this->subscribe($this->trustA, $plan);
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);

    // Still in the trial on its last day.
    $this->travelTo(CarbonImmutable::parse('2027-07-01 00:30', 'Asia/Kolkata'));
    Artisan::call('subscriptions:advance');
    expect(Subscription::on('platform')->value('status')->value)->toBe('trial');

    $this->travelTo(CarbonImmutable::parse('2027-07-02 00:30', 'Asia/Kolkata'));
    Artisan::call('subscriptions:advance');
    $subscription = Subscription::on('platform')->sole();
    expect($subscription->status->value)->toBe('grace')
        ->and($subscription->grace_ends_on?->toDateString())->toBe('2027-07-16')
        ->and(organizationStatus($this->trustA))->toBe('grace')
        ->and(organizationStatus($this->trustB))->toBe('active');

    // Grace is normal use.
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->put('/api/v1/me/notification-preferences', ['quiet_hours' => ['from' => '21:00', 'to' => '07:00'], 'choices' => []])->assertSuccessful();

    $this->travelTo(CarbonImmutable::parse('2027-07-17 00:30', 'Asia/Kolkata'));
    Artisan::call('subscriptions:advance');
    expect(Subscription::on('platform')->value('status')->value)->toBe('expired')
        ->and(organizationStatus($this->trustA))->toBe('suspended');

    // Signed in again: two weeks is past the staff idle timeout.
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->put('/api/v1/me/notification-preferences', ['quiet_hours' => ['from' => '21:00', 'to' => '07:00'], 'choices' => []])->assertForbidden();
    $priya->get('/api/v1/me')->assertOk()->assertJsonPath('data.workspace.status', 'suspended');

    // Logged with the reason and no person.
    $logs = AuditLog::on('platform')->where('event', 'organization.status_changed')->orderBy('id')->get();
    expect($logs->pluck('reason')->all())->toBe(['Trial ended on 01/07/2027.', 'Grace period ended on 16/07/2027.'])
        ->and($logs->pluck('user_id')->unique()->all())->toBe([null]);

    // Renewing brings it back.
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    $meena->post('/api/v1/platform/organizations/'.orgId($this->trustA).'/subscription/renew', ['ends_on' => '2028-06-30', 'reason' => 'Invoice VM/2027/207 paid'])->assertOk()
        ->assertJsonPath('data.subscription.status', 'active');
    expect(organizationStatus($this->trustA))->toBe('active');
});

it('leaves an organization suspended by hand alone when its paid period ends', function () {
    $this->subscribe($this->trustA, $this->makePlan('standard'), CarbonImmutable::parse('2027-06-10'));
    DB::connection('owner')->table('organizations')->where('id', $this->trustA->id)->update(['status' => 'suspended']);

    $this->travelTo(CarbonImmutable::parse('2027-06-12 00:30', 'Asia/Kolkata'));
    Artisan::call('subscriptions:advance');

    expect(Subscription::on('platform')->value('status')->value)->toBe('grace')
        ->and(organizationStatus($this->trustA))->toBe('suspended');
});

it('lengthens a trial, which also ends its grace', function () {
    $this->subscribe($this->trustA, $this->makePlan('standard'));
    $this->travelTo(CarbonImmutable::parse('2027-07-05 10:00', 'Asia/Kolkata'));
    Artisan::call('subscriptions:advance');
    expect(organizationStatus($this->trustA))->toBe('grace');

    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    $meena->put('/api/v1/platform/organizations/'.orgId($this->trustA).'/subscription', ['trial_ends_on' => '2027-07-31', 'reason' => 'Waiting for the board meeting'])->assertOk()
        ->assertJsonPath('data.subscription.status', 'trial')
        ->assertJsonPath('data.subscription.trial_ends_on', '2027-07-31')
        ->assertJsonPath('data.subscription.grace_ends_on', null);
    expect(organizationStatus($this->trustA))->toBe('active');
});

it('refuses another school above the plan\'s limit until it is raised for the organization', function () {
    $this->subscribe($this->trustA, $this->makePlan('standard', ['schools' => ['limit' => 2]]));
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    $id = orgId($this->trustA);
    $school = ['name' => 'Sri Vidya Matriculation School, Salem', 'slug' => 'sri-vidya-salem'];

    $meena->post("/api/v1/platform/organizations/{$id}/schools", $school)->assertStatus(422)
        ->assertJsonValidationErrors(['name' => 'The plan allows 2 schools. Change the plan or raise the limit first.']);

    $meena->put("/api/v1/platform/organizations/{$id}/overrides", ['feature' => 'schools', 'school' => $this->chennai->ulid, 'value' => 3, 'reason' => 'x'])
        ->assertStatus(422)->assertJsonValidationErrors('school');
    $meena->put("/api/v1/platform/organizations/{$id}/overrides", ['feature' => 'schools', 'value' => true, 'reason' => 'x'])
        ->assertStatus(422)->assertJsonValidationErrors('value');
    $meena->put("/api/v1/platform/organizations/{$id}/overrides", ['feature' => 'schools', 'value' => 3, 'reason' => 'Salem campus agreed at the same price'])->assertOk()
        ->assertJsonPath('data.features', fn ($rows) => collect($rows)->firstWhere('key', 'schools') === [
            'key' => 'schools', 'module' => 'console', 'kind' => 'limit', 'plan' => 2, 'effective' => 3, 'used' => 2,
            'override' => ['value' => 3, 'reason' => 'Salem campus agreed at the same price'], 'school_overrides' => [],
        ]);

    $meena->post("/api/v1/platform/organizations/{$id}/schools", $school)->assertCreated();

    $meena->delete("/api/v1/platform/organizations/{$id}/overrides", ['feature' => 'schools', 'reason' => 'Back to the plan'])->assertOk();
    expect(AuditLog::on('platform')->where('subject_type', 'feature_override')->orderBy('id')->pluck('event')->all())->toBe(['feature_override.set', 'feature_override.removed']);
});

it('allows custom domains only where the plan or an override does, school by school', function () {
    $this->subscribe($this->trustA, $this->makePlan('standard', ['custom_domains' => ['enabled' => false]]));
    $meena = $this->signInToConsole($this->meena, ['super_admin']);

    $meena->post("/api/v1/platform/schools/{$this->chennai->ulid}/domains", ['host' => 'erp.srividya.edu.in'])->assertStatus(422)
        ->assertJsonValidationErrors(['host' => 'This school\'s plan does not include custom domains. Change the plan or allow them for the school first.']);

    $meena->put('/api/v1/platform/organizations/'.orgId($this->trustA).'/overrides', ['feature' => 'custom_domains', 'school' => $this->chennai->ulid, 'value' => true, 'reason' => 'Paid add-on'])->assertOk()
        ->assertJsonPath('data.features', fn ($rows) => collect($rows)->firstWhere('key', 'custom_domains')['schools'] === [['id' => $this->chennai->ulid, 'name' => 'Sri Vidya Matriculation School, Chennai', 'effective' => true]]);

    $meena->post("/api/v1/platform/schools/{$this->chennai->ulid}/domains", ['host' => 'erp.srividya.edu.in'])->assertCreated();
    $meena->post("/api/v1/platform/schools/{$this->madurai->ulid}/domains", ['host' => 'erp-madurai.srividya.edu.in'])->assertStatus(422);
});

it('refuses an upload that would take the organization past its storage, counting every school', function () {
    // Upload links are signed against the real clock.
    $this->travelBack();
    $this->subscribe($this->trustA, $this->makePlan('standard', ['storage_gb' => ['limit' => 1]]));
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    FileCategories::define(new FileCategory('test_photo', ['image/jpeg' => ['jpg']], 1_048_576));

    // Madurai already holds almost a gigabyte.
    DB::connection('owner')->table('files')->insert([
        'ulid' => (string) str()->ulid(), 'organization_id' => $this->trustA->id, 'school_id' => $this->madurai->id,
        'disk' => 'files', 'path' => 'org/x/school/y/test/1', 'original_name' => 'archive.zip', 'mime' => 'application/zip',
        'size_bytes' => 1024 ** 3 - 1000, 'checksum' => str_repeat('a', 64), 'category' => 'test_photo', 'scan_status' => 'clean',
        'uploaded_by' => $this->priya->id, 'uploaded_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->post('/api/v1/files', ['category' => 'test_photo', 'name' => 'photo.jpg', 'size' => 2000, 'type' => 'image/jpeg'])
        ->assertStatus(422)->assertJsonValidationErrors(['size' => 'Your plan\'s storage of 1 GB is full. Ask the platform team to raise it.']);
    $priya->post('/api/v1/files', ['category' => 'test_photo', 'name' => 'photo.jpg', 'size' => 900, 'type' => 'image/jpeg'])->assertCreated();
});

it('is not limited by a plan before any subscription exists', function () {
    $snapshot = $this->inSchool($this->chennai, fn () => app(Entitlements::class)->snapshot());

    expect($snapshot->managed())->toBeFalse()
        ->and($snapshot->allows('whatsapp'))->toBeTrue()
        ->and($snapshot->limit('schools'))->toBeNull();
});

it('keeps the last plan\'s limits once a subscription has ended', function () {
    $this->subscribe($this->trustA, $this->makePlan('standard', ['whatsapp' => ['enabled' => false]]));
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    $meena->post('/api/v1/platform/organizations/'.orgId($this->trustA).'/subscription/cancel', ['reason' => 'Left'])->assertOk();

    $snapshot = $this->inSchool($this->chennai, fn () => app(Entitlements::class)->snapshot());
    expect($snapshot->managed())->toBeTrue()->and($snapshot->allows('whatsapp'))->toBeFalse();
});

it('shows plan flags in /me and the subscription to the organization\'s admins only', function () {
    $this->subscribe($this->trustA, $this->makePlan('standard', ['whatsapp' => ['enabled' => true], 'voice' => ['enabled' => false]]));
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $this->giveRoles($this->lakshmi, $this->trustA, ['group_admin']);
    $this->addOrganizationHost($this->trustA);

    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->get('/api/v1/me')->assertOk()
        ->assertJsonPath('data.features.whatsapp', true)
        ->assertJsonPath('data.features.voice', false)
        ->assertJsonPath('data.workspace', ['status' => 'active', 'subscription' => null]);
    $priya->get('/api/v1/subscription')->assertForbidden();

    $lakshmi = $this->signIn('sri-vidya-trust.vidyamesh.localhost', 'lakshmi@srividya.example');
    $lakshmi->get('/api/v1/me')->assertOk()
        ->assertJsonPath('data.workspace.subscription.status', 'trial')
        ->assertJsonPath('data.workspace.subscription.trial_ends_on', '2027-07-01');
    $lakshmi->get('/api/v1/subscription')->assertOk()
        ->assertJsonPath('data.subscription.plan.name', 'Standard (sample)')
        ->assertJsonPath('data.features', fn ($rows) => collect($rows)->firstWhere('key', 'schools') === [
            'key' => 'schools', 'module' => 'console', 'kind' => 'limit', 'plan' => 1, 'effective' => 1, 'used' => 2,
        ])
        ->assertJsonMissingPath('data.features.0.override');
});

it('adds new features to every plan with their default, and marks removed ones', function () {
    $plan = $this->makePlan('standard');
    DB::connection('owner')->table('plan_features')->where('plan_id', $plan->id)->delete();
    DB::connection('owner')->table('features')->insert(['key' => 'old_feature', 'module' => 'console', 'kind' => 'flag', 'created_at' => now(), 'updated_at' => now()]);

    Artisan::call('access:sync');

    $rows = DB::connection('owner')->table('plan_features')->join('features', 'features.id', '=', 'plan_features.feature_id')
        ->where('plan_id', $plan->id)->pluck('limit_value', 'key')->all();
    expect(array_keys($rows))->toEqualCanonicalizing(['schools', 'storage_gb', 'custom_domains', 'whatsapp', 'voice'])
        ->and($rows['schools'])->toBe(1)
        ->and($rows['storage_gb'])->toBe(10);
    expect(DB::connection('owner')->table('features')->where('key', 'old_feature')->value('removed_at'))->not->toBeNull();
});
