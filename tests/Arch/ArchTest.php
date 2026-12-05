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
