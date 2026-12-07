<?php

use App\Platform\Audit\Models\AuditLog;
use App\Platform\Console\Subscriptions\FeatureOverrides;
use App\Platform\Console\Subscriptions\Subscriptions;
use App\Platform\Modules\Exceptions\ModuleSwitchRefused;
use App\Platform\Modules\Models\SchoolFeaturePeriod;
use App\Platform\Modules\Modules;
use App\Platform\Plans\Enums\FeatureKind;
use App\Platform\Plans\PlanFeatureRegistry;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
| Module switches (decision 80; docs/architecture/11, Section 14).
| Two test-only modules stand in for real ones (tests/Support/Modules/UseProbeModules.php).
*/

beforeEach(function () {
    $this->useProbeModules();
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
});

it('keeps every optional module off until the school switches it on', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $me = $priya->get('/api/v1/me')->assertOk();
    expect($me->json('data.permissions'))->not->toContain('audit.log.view')->toContain('school.profile.view')
        ->and($me->json('data.features.probe'))->toBeFalse()
        ->and($me->json('data.features.probe_extras'))->toBeFalse();

    // A route guarded by one of the module's permissions, and one guarded only by the module.
    $priya->get('/api/v1/audit-logs')->assertForbidden();
    $priya->get('/api/v1/probe/ping')->assertForbidden()->assertJsonPath('code', 'module_off')->assertJsonPath('module', 'probe');
});

it('opens the module everywhere at once when the school switches it on, and only in that school', function () {
    $this->switchModule($this->chennai, 'probe');

    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $me = $priya->get('/api/v1/me')->assertOk();
    expect($me->json('data.permissions'))->toContain('audit.log.view')
        ->and($me->json('data.features.probe'))->toBeTrue()
        ->and($me->json('data.features.probe_extras'))->toBeFalse();
    $priya->get('/api/v1/audit-logs')->assertOk();
    $priya->get('/api/v1/probe/ping')->assertOk()->assertJsonPath('data', 'pong');

    // The other school of the same organization made no such choice.
    expect($this->inSchool($this->madurai, fn () => app(Modules::class)->enabled('probe')))->toBeFalse();
});

it('closes the module again when it is switched off, and keeps the roles as they were', function () {
    $this->switchModule($this->chennai, 'probe');
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->get('/api/v1/audit-logs')->assertOk();

    $this->switchModule($this->chennai, 'probe', false);
    $priya->get('/api/v1/audit-logs')->assertForbidden();
    $priya->get('/api/v1/probe/ping')->assertForbidden();
    expect($priya->get('/api/v1/me')->json('data.permissions'))->not->toContain('audit.log.view');

    // Nothing was taken out of the role: switching on brings it straight back.
    $this->switchModule($this->chennai, 'probe');
    $priya->get('/api/v1/audit-logs')->assertOk();
});

it('does not offer a switched-off module\'s permissions in the role editor', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $names = fn () => collect($priya->get('/api/v1/access/permissions')->assertOk()->json('data'))->flatMap(fn (array $group) => array_column($group['permissions'], 'name'))->all();

    expect($names())->not->toContain('audit.log.view')->toContain('school.profile.view');

    $this->switchModule($this->chennai, 'probe');
    expect($names())->toContain('audit.log.view');
});

it('lets the school choose only among what its plan includes', function () {
    $without = $this->makePlan('basic');
    $with = $this->makePlan('complete', ['probe' => ['enabled' => true]]);
    $this->subscribe($this->trustA, $without);

    expect(fn () => $this->switchModule($this->chennai, 'probe'))->toThrow(fn (ModuleSwitchRefused $e) => expect($e->reason)->toBe(ModuleSwitchRefused::NOT_IN_PLAN));
    expect($this->inSchool($this->chennai, fn () => app(Modules::class)->available('probe')))->toBeFalse();

    app(Subscriptions::class)->change($this->trustA, $with, null, null, 'Upgrade');
    app()->forgetInstance(Modules::class);

    // In the plan now, and still off until the school chooses it.
    expect($this->inSchool($this->chennai, fn () => [app(Modules::class)->available('probe'), app(Modules::class)->enabled('probe')]))->toBe([true, false]);
    $this->switchModule($this->chennai, 'probe');
    expect($this->inSchool($this->chennai, fn () => app(Modules::class)->enabled('probe')))->toBeTrue();
});

it('switches the module off when the plan takes it away, and keeps the school\'s choice for its return', function () {
    $with = $this->makePlan('complete', ['probe' => ['enabled' => true]]);
    $this->subscribe($this->trustA, $with);
    $this->switchModule($this->chennai, 'probe');
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->get('/api/v1/probe/ping')->assertOk();

    // The console switches it off for this school: off at once, whatever the school chose.
    app(FeatureOverrides::class)->set($this->trustA, 'probe', $this->chennai, false, 'Unpaid add-on');
    $priya->get('/api/v1/probe/ping')->assertForbidden();
    $priya->get('/api/v1/audit-logs')->assertForbidden();
    expect($this->inSchool($this->chennai, fn () => SchoolFeaturePeriod::query()->whereNull('ended_at')->pluck('feature')->all()))->toBe(['probe']);

    app(FeatureOverrides::class)->remove($this->trustA, 'probe', $this->chennai, 'Paid');
    $priya->get('/api/v1/probe/ping')->assertOk();
});

it('refuses to switch a module on without what it requires, and off while something needs it', function () {
    expect(fn () => $this->switchModule($this->chennai, 'probe_extra'))
        ->toThrow(fn (ModuleSwitchRefused $e) => expect([$e->reason, $e->modules])->toBe([ModuleSwitchRefused::NEEDS, ['probe']]));
    expect(fn () => $this->switchModule($this->chennai, 'probe_extras'))
        ->toThrow(fn (ModuleSwitchRefused $e) => expect([$e->reason, $e->modules])->toBe([ModuleSwitchRefused::NEEDS, ['probe']]));

    $this->switchModule($this->chennai, 'probe');
    $this->switchModule($this->chennai, 'probe_extra');
    $this->switchModule($this->chennai, 'probe_extras');
    expect($this->inSchool($this->chennai, fn () => app(Modules::class)->all()))->toBe(['fees' => false, 'probe' => true, 'probe_extra' => true, 'full_aadhaar' => false, 'probe_extras' => true]);

    expect(fn () => $this->switchModule($this->chennai, 'probe', false))
        ->toThrow(fn (ModuleSwitchRefused $e) => expect([$e->reason, $e->modules])->toBe([ModuleSwitchRefused::NEEDED_BY, ['probe_extra', 'probe_extras']]));

    $this->switchModule($this->chennai, 'probe_extra', false);
    $this->switchModule($this->chennai, 'probe_extras', false);
    $this->switchModule($this->chennai, 'probe', false);
    expect($this->inSchool($this->chennai, fn () => app(Modules::class)->all()))->toBe(['fees' => false, 'probe' => false, 'probe_extra' => false, 'full_aadhaar' => false, 'probe_extras' => false]);
});

it('keeps a record of every period a module was on, which cannot be deleted', function () {
    $this->switchModule($this->chennai, 'probe', true, $this->priya->id);
    $this->switchModule($this->chennai, 'probe', true, $this->priya->id); // already on: nothing new
    $this->switchModule($this->chennai, 'probe', false, $this->priya->id);
    $this->switchModule($this->chennai, 'probe', true, $this->priya->id);

    $this->inSchool($this->chennai, function () {
        $periods = SchoolFeaturePeriod::query()->orderBy('id')->get();

        expect($periods)->toHaveCount(2)
            ->and($periods[0]->ended_at)->not->toBeNull()
            ->and($periods[0]->end_reason)->toBe('Not used this year')
            ->and([$periods[0]->started_by, $periods[0]->ended_by])->toBe([$this->priya->id, $this->priya->id])
            ->and($periods[1]->ended_at)->toBeNull();

        expect(AuditLog::query()->whereIn('event', ['modules.switched_on', 'modules.switched_off'])->orderBy('id')->pluck('event')->all())
            ->toBe(['modules.switched_on', 'modules.switched_off', 'modules.switched_on']);

        expect(fn () => DB::transaction(fn () => SchoolFeaturePeriod::query()->delete()))->toThrow(QueryException::class);
    });
});

it('shows a module at the organization\'s own address when any of its schools uses it', function () {
    $this->giveRoles($this->lakshmi, $this->trustA, ['group_admin']);
    $this->addOrganizationHost($this->trustA);
    $host = 'sri-vidya-trust.vidyamesh.localhost';
    $lakshmi = $this->signIn($host, 'lakshmi@srividya.example');

    $lakshmi->get('/api/v1/audit-logs')->assertForbidden();

    $this->switchModule($this->madurai, 'probe');
    $lakshmi->get('/api/v1/audit-logs')->assertOk();
});

it('makes every optional module a plan flag, off until a plan includes it', function () {
    $features = app(PlanFeatureRegistry::class)->all();

    expect($features['probe'])->toBe(['module' => 'probe', 'kind' => FeatureKind::Flag, 'default' => false, 'school' => true])
        ->and($features['probe_extras'])->toBe(['module' => 'probe', 'kind' => FeatureKind::Flag, 'default' => false, 'school' => true])
        ->and($features['whatsapp']['school'])->toBeFalse()
        ->and($features)->not->toHaveKey('school_setup');

    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    $this->makePlan('basic');
    $meena->get('/api/v1/platform/plans')->assertOk()->assertJsonPath('data.0.features.probe', false);
});

it('never switches a core module, and never answers for something that is not a module', function () {
    expect(app(Modules::class)->enabled('school_setup'))->toBeTrue()
        ->and($this->inSchool($this->chennai, fn () => app(Modules::class)->all()))->not->toHaveKey('school_setup');

    expect(fn () => $this->switchModule($this->chennai, 'school_setup', false))->toThrow(InvalidArgumentException::class);
    expect(fn () => app(Modules::class)->enabled('whatsapp'))->toThrow(InvalidArgumentException::class);
    expect(fn () => app(Modules::class)->enabled('nothing'))->toThrow(InvalidArgumentException::class);
});
