<?php

/*
| Tenant context outside HTTP: queued jobs, scheduled fan-out, and the cache.
*/

use App\Platform\Console\Actions\ChangeOrganizationStatus;
use App\Platform\Tenancy\Enums\OrganizationStatus;
use App\Platform\Tenancy\Exceptions\MissingTenantContext;
use App\Platform\Tenancy\Queue\SchoolFanOut;
use App\Platform\Tenancy\Support\TenantCache;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProbeNote;
use Tests\Support\RecordScopeJob;
use Tests\Support\WriteNoteJob;

beforeEach(function () {
    $this->trustA = $this->makeOrganization('sri-vidya-trust');
    $this->schoolA1 = $this->makeSchool($this->trustA, 'sri-vidya-chennai');
    $this->schoolA2 = $this->makeSchool($this->trustA, 'sri-vidya-madurai');
    $this->trustB = $this->makeOrganization('bharathi-society', 'Bharathi Educational Society');
    $this->schoolB1 = $this->makeSchool($this->trustB, 'bharathi-coimbatore', 'Bharathi Vidyalaya');
});

$notes = fn () => DB::connection('platform')->table('probe_notes')->orderBy('id')->get(['school_id', 'body'])
    ->map(fn ($row) => [$row->school_id, $row->body])->all();

// Note: the dispatches below are statements, not return values. A pending dispatch is
// sent when the object is destroyed, so returning it from the closure would send it
// after the context had ended.
it('runs a queued job in the school it was dispatched from, on a real worker', function () use ($notes) {
    config(['queue.default' => 'database']);

    $this->inSchool($this->schoolA1, function () {
        WriteNoteJob::dispatch('from Chennai');
    });
    $this->inSchool($this->schoolB1, function () {
        WriteNoteJob::dispatch('from Coimbatore');
    });

    // The worker starts with no context of its own.
    expect(app(Tenancy::class)->current())->toBeNull();

    Artisan::call('queue:work', ['--once' => true, '--queue' => 'default']);
    expect($this->sessionSettings()['organization_id'])->toBe('');
    Artisan::call('queue:work', ['--once' => true, '--queue' => 'default']);

    expect($notes())->toBe([
        [$this->schoolA1->id, 'from Chennai'],
        [$this->schoolB1->id, 'from Coimbatore'],
    ]);
    expect(app(Tenancy::class)->current())->toBeNull();
    expect($this->sessionSettings())->toBe(['scope' => '', 'organization_id' => '', 'school_id' => '', 'user_id' => '']);
});

it('fails a tenant job that was dispatched with no context', function () use ($notes) {
    config(['queue.default' => 'database']);

    WriteNoteJob::dispatch('from nowhere');
    Artisan::call('queue:work', ['--once' => true, '--tries' => 1]);

    expect($notes())->toBe([]);
    expect(DB::connection('platform')->table('failed_jobs')->value('exception'))->toContain(MissingTenantContext::class);
    expect($this->sessionSettings()['organization_id'])->toBe('');
});

it('clears the context after a job that fails', function () {
    config(['queue.default' => 'database']);

    $this->inSchool($this->schoolA1, function () {
        WriteNoteJob::dispatch(str_repeat('x', 300));
    }); // too long for the column
    Artisan::call('queue:work', ['--once' => true, '--tries' => 1]);

    expect(DB::connection('platform')->table('failed_jobs')->count())->toBe(1);
    expect(app(Tenancy::class)->current())->toBeNull();
    expect($this->sessionSettings()['organization_id'])->toBe('');
});

it('runs a platform job in platform scope', function () {
    RecordScopeJob::$seen = null;
    RecordScopeJob::dispatch();

    expect(RecordScopeJob::$seen)->toBe('platform');
    expect(app(Tenancy::class)->current())->toBeNull();
});

it('keeps the caller\'s context when a job runs inline', function () use ($notes) {
    $this->inSchool($this->schoolA1, function () {
        $this->inSchool($this->schoolB1, function () {
            WriteNoteJob::dispatch('queued for Coimbatore');
        });
        WriteNoteJob::dispatch('inline for Chennai');

        expect(app(Tenancy::class)->current()->schoolId)->toBe($this->schoolA1->id);
        expect(ProbeNote::pluck('body')->all())->toBe(['inline for Chennai']);
    });

    expect($notes())->toBe([
        [$this->schoolB1->id, 'queued for Coimbatore'],
        [$this->schoolA1->id, 'inline for Chennai'],
    ]);
});

it('fans scheduled work out to each active school in its own context', function () use ($notes) {
    app(ChangeOrganizationStatus::class)
        ->handle($this->trustB, OrganizationStatus::Suspended);

    $visited = app(SchoolFanOut::class)->eachActiveSchool(function (TenantContext $context) {
        WriteNoteJob::dispatch("nightly for school {$context->schoolId}");
    });

    expect($visited)->toBe(2);
    expect($notes())->toBe([
        [$this->schoolA1->id, "nightly for school {$this->schoolA1->id}"],
        [$this->schoolA2->id, "nightly for school {$this->schoolA2->id}"],
    ]);
    expect(app(Tenancy::class)->current())->toBeNull();
});

it('keeps each school\'s cache entries apart', function () {
    $cache = app(TenantCache::class);

    $this->inSchool($this->schoolA1, fn () => $cache->put('dashboard', 'Chennai numbers', 60));
    $this->inSchool($this->schoolB1, fn () => $cache->put('dashboard', 'Coimbatore numbers', 60));

    $this->inSchool($this->schoolA1, fn () => expect($cache->get('dashboard'))->toBe('Chennai numbers'));
    $this->inSchool($this->schoolA2, fn () => expect($cache->get('dashboard'))->toBeNull());
    $this->inSchool($this->schoolB1, fn () => expect($cache->get('dashboard'))->toBe('Coimbatore numbers'));
    $this->inOrganization($this->trustA, fn () => expect($cache->get('dashboard'))->toBeNull());

    expect(fn () => $cache->get('dashboard'))->toThrow(MissingTenantContext::class);
});
