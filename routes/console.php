<?php

use App\Platform\Console\Actions\SyncAccessCatalog;
use Illuminate\Support\Facades\Artisan;

// Scheduled tasks and console commands are registered here as they are built.

Artisan::command('access:sync', function (SyncAccessCatalog $sync) {
    $result = $sync->handle();

    $this->info("Permissions: {$result['permissions']} defined, {$result['removed']} removed.");
    $this->info("Default roles: {$result['roles_added']} added, {$result['roles_updated']} updated to match their template.");
})->purpose('Make the permission catalogue and every scope\'s default roles match the code (run on every deploy)');
