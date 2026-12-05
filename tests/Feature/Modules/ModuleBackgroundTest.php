<?php

use App\Platform\Modules\Modules;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Log;
use Tests\Support\Modules\Probe\ProbeDues;
use Tests\Support\Modules\Probe\ProbeEvent;
use Tests\Support\Modules\Probe\ProbeJob;
use Tests\Support\Modules\Probe\ProbeListener;
use Tests\Support\Modules\Probe\ProbeServiceProvider;

/*
| What a module does in the background stops where the module is off (decision 80;
| docs/architecture/11, Section 14.5): scheduled work, queued jobs, listeners, and the
| answers it gives other modules through a contract.
*/

beforeEach(function () {
    $this->useProbeModules();
    $this->seedPeople();
    ProbeJob::$runs = 0;
    ProbeListener::$heard = [];
    ProbeServiceProvider::$visited = [];
});

it('runs a module\'s scheduled work only for the schools that use it', function () {
    $this->switchModule($this->madurai, 'probe');

    $this->artisan('probe:remind')->expectsOutput('Schools using the module: 1.')->assertSuccessful();
    expect(ProbeServiceProvider::$visited)->toBe([$this->madurai->id]);

    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'probe:remind'));
    expect($event?->expression)->toBe('0 7 * * *')
        ->and($event?->timezone)->toBe('Asia/Kolkata');
});

it('drops a module\'s queued job where the module is off, without failing it', function () {
    Log::spy();
    $dispatch = fn () => app(Tenancy::class)->run(TenantContext::school($this->chennai->organization_id, $this->chennai->id), function () {
        ProbeJob::dispatch();
    });

    $dispatch();
    expect(ProbeJob::$runs)->toBe(0);
    Log::shouldHaveReceived('info')->with('Job skipped: its module is off in this school.', ['job' => ProbeJob::class, 'module' => 'probe']);

    $this->switchModule($this->chennai, 'probe');
    $dispatch();
    expect(ProbeJob::$runs)->toBe(1);
});

it('drops a job that was queued while the module was on, when it runs after the module went off', function () {
    $this->switchModule($this->chennai, 'probe');
    $context = TenantContext::school($this->chennai->organization_id, $this->chennai->id);
    $job = new ProbeJob;

    $this->switchModule($this->chennai, 'probe', false);
    app(Tenancy::class)->run($context, fn () => dispatch_sync($job));

    expect(ProbeJob::$runs)->toBe(0);
});

it('does not call a module\'s listeners where it is off, queued or not', function () {
    $raise = fn ($school) => app(Tenancy::class)->run(TenantContext::school($school->organization_id, $school->id), fn () => event(new ProbeEvent));

    $raise($this->chennai);
    expect(ProbeListener::$heard)->toBe([]);

    $this->switchModule($this->chennai, 'probe');
    $raise($this->chennai);
    $raise($this->madurai);
    expect(ProbeListener::$heard)->toBe(['now:withdrawn', 'queued:withdrawn']);
});

it('gives other modules the owner\'s answer for when it is off', function () {
    $owed = fn () => $this->inSchool($this->chennai, fn () => app(ProbeDues::class)->owed());

    expect($owed())->toBe('0.00');

    $this->switchModule($this->chennai, 'probe');
    app(Modules::class)->forget();
    expect($owed())->toBe('4650.00');
});
