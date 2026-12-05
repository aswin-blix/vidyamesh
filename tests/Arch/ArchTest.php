<?php

/*
| Architecture rules from docs/architecture/06-folder-structure.md.
| More rules are added as Platform and Modules code arrives.
*/

arch('no debugging calls are left in the code')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'die', 'exit'])
    ->not->toBeUsed();

arch('application code never reads env() directly')
    ->expect('env')
    ->not->toBeUsedIn('App');

arch('Platform code never depends on business modules')
    ->expect('App\Platform')
    ->not->toUse('App\Modules');

arch('Integrations never depend on Platform or business modules')
    ->expect('App\Integrations')
    ->not->toUse(['App\Platform', 'App\Modules']);

// Module switches (decision 80): a module reaches routes, listeners, the schedule and the
// per-school fan-out only through ModuleServiceProvider, which keeps each behind its switch.
arch('business modules never register routes, listeners or scheduled work themselves')
    ->expect('App\Modules')
    ->not->toUse([
        'Illuminate\Support\Facades\Route',
        'Illuminate\Support\Facades\Event',
        'Illuminate\Support\Facades\Schedule',
        'Illuminate\Support\Facades\Artisan',
        'Illuminate\Console\Scheduling\Schedule',
        'App\Platform\Tenancy\Queue\SchoolFanOut',
    ]);
