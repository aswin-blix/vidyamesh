<?php

use App\Platform\Access\Models\Role;
use App\Platform\Approvals\Approvals;
use App\Platform\Approvals\StepDefinition;
use App\Platform\Approvals\WorkflowDefinition;
use App\Platform\Audit\Models\AuditLog;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Modules\Ownership;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Tests\Support\Modules\Probe\ProbeSwitchOffCheck;
use Tests\Support\NoteApprovalHandler;
use Tests\Support\ProbeNote;

/*
| Settings → Modules through the API (decision 80; docs/architecture/11, Section 14.6).
*/

beforeEach(function () {
    $this->useProbeModules();
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    ProbeSwitchOffCheck::$unsettledPayments = 0;
    ProbeSwitchOffCheck::$reminders = 0;
});

afterEach(function () {
    $list = new ReflectionProperty(Approvals::class, 'definitions');
    $list->setValue(null, array_diff_key($list->getValue(), ['probe.refund' => true]));
    Ownership::record(Approvals::KIND, 'probe.refund');
});

it('lists the modules and parts a school can switch, with what each needs', function () {
    $this->switchModule($this->chennai, 'probe');

    $rows = collect($this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')->get('/api/v1/school/modules')->assertOk()->json('data'))->keyBy('key');

    expect($rows->keys()->sort()->values()->all())->toBe(['fees', 'full_aadhaar', 'probe', 'probe_extra', 'probe_extras'])
        // A part of a core module (decision 96): nothing it needs, nothing needs it.
        ->and($rows['full_aadhaar'])->toMatchArray(['kind' => 'part', 'module' => 'students', 'on' => false, 'available' => true, 'missing' => [], 'needed_by' => []])
        ->and($rows['probe'])->toMatchArray(['kind' => 'module', 'module' => 'probe', 'on' => true, 'available' => true, 'requires' => [], 'missing' => [], 'needed_by' => ['probe_extra', 'probe_extras']])
        ->and($rows['probe']['since'])->not->toBeNull()
        ->and($rows['probe_extra'])->toMatchArray(['kind' => 'module', 'on' => false, 'requires' => ['probe'], 'missing' => []])
        ->and($rows['probe_extras'])->toMatchArray(['kind' => 'part', 'module' => 'probe', 'on' => false]);
});

it('offers what a module needs, and switches them on together only when asked', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $priya->post('/api/v1/school/modules/probe_extra/on')->assertStatus(422)
        ->assertJsonPath('code', 'needs')->assertJsonPath('modules', ['probe']);

    $priya->post('/api/v1/school/modules/probe_extra/on', ['with_requirements' => true])->assertOk()
        ->assertJsonPath('data.switched_on', ['probe', 'probe_extra']);

    $priya->post('/api/v1/school/modules/probe_extra/on')->assertOk()->assertJsonPath('data.switched_on', []);
});

it('refuses to switch off what another module needs, and asks for a reason', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->post('/api/v1/school/modules/probe_extra/on', ['with_requirements' => true])->assertOk();

    $priya->post('/api/v1/school/modules/probe/off', ['reason' => 'Not used'])->assertStatus(422)
        ->assertJsonPath('code', 'needed_by')->assertJsonPath('modules', ['probe_extra']);
    $priya->post('/api/v1/school/modules/probe_extra/off')->assertStatus(422)->assertJsonValidationErrors('reason');

    $priya->post('/api/v1/school/modules/probe_extra/off', ['reason' => 'Not used this year'])->assertOk();
    $priya->post('/api/v1/school/modules/probe/off', ['reason' => 'Not used this year'])->assertOk();

    expect($this->inSchool($this->chennai, fn () => AuditLog::query()->where('event', 'modules.switched_off')->pluck('reason')->all()))
        ->toBe(['Not used this year', 'Not used this year']);
});

it('blocks switching off while work is unfinished, and shows warnings to read first', function () {
    $this->switchModule($this->chennai, 'probe');
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    ProbeSwitchOffCheck::$unsettledPayments = 2;
    ProbeSwitchOffCheck::$reminders = 40;

    $priya->get('/api/v1/school/modules/probe/review')->assertOk()
        ->assertJsonPath('data.blocks', [['message' => 'Payments not settled: 2', 'count' => 2, 'link' => '/payments']])
        ->assertJsonPath('data.warnings', [['message' => 'Reminders that will stop: 40', 'count' => 40, 'link' => null]]);
    $priya->post('/api/v1/school/modules/probe/off', ['reason' => 'Not used'])->assertStatus(422)->assertJsonPath('code', 'blocked');

    // Warnings alone do not stop it: the person has read them and given a reason.
    ProbeSwitchOffCheck::$unsettledPayments = 0;
    $priya->post('/api/v1/school/modules/probe/off', ['reason' => 'Read the warnings'])->assertOk();
});

it('blocks switching off while one of the module\'s approvals is waiting', function () {
    Ownership::declaring('probe', fn () => Approvals::define(new WorkflowDefinition('probe.refund', 'Refund', NoteApprovalHandler::class, [new StepDefinition('accountant')])));
    $karthik = $this->makeUser('Karthik Subramanian', '9840012345');
    $this->grant($karthik, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($karthik, $this->chennai, ['accountant']);
    $this->switchModule($this->chennai, 'probe');

    app(Tenancy::class)->run(TenantContext::school($this->chennai->organization_id, $this->chennai->id)->withUser($this->priya->id), function () {
        app(Approvals::class)->request('probe.refund', ProbeNote::query()->create(['body' => 'Refund']), 'Refund ₹4650.00', [], '4650.00');
    });

    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->get('/api/v1/school/modules/probe/review')->assertJsonPath('data.blocks.0.count', 1)
        ->assertJsonPath('data.blocks.0.link', '/approvals?box=all')
        ->assertJsonPath('data.blocks.0.message', trans_choice('modules.findings.approvals_waiting', 1, ['count' => 1]));
    $priya->post('/api/v1/school/modules/probe/off', ['reason' => 'Not used'])->assertStatus(422)->assertJsonPath('code', 'blocked');
});

it('refuses a module the plan does not include, and anything that is not a module', function () {
    $this->subscribe($this->trustA, $this->makePlan('basic'));
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $priya->post('/api/v1/school/modules/probe/on')->assertStatus(422)->assertJsonPath('code', 'not_in_plan');
    $priya->post('/api/v1/school/modules/school_setup/off', ['reason' => 'Not needed'])->assertNotFound();
    $priya->post('/api/v1/school/modules/whatsapp/on')->assertNotFound();
});

it('lets only those who may manage modules switch them, and only at a school\'s address', function () {
    $this->giveRoles($this->priya, $this->chennai, ['vice_principal']);
    $this->membershipOf($this->priya, $this->chennai)->roles()->detach(
        $this->inSchool($this->chennai, fn () => Role::query()->where('template_key', 'school_admin')->value('id'))
    );
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->get('/api/v1/school/modules')->assertForbidden();
    $priya->post('/api/v1/school/modules/probe/on')->assertForbidden();

    $this->giveRoles($this->lakshmi, $this->trustA, ['group_admin']);
    $this->addOrganizationHost($this->trustA);
    $this->signIn('sri-vidya-trust.vidyamesh.localhost', 'lakshmi@srividya.example')->get('/api/v1/school/modules')->assertForbidden();
});
