<?php

use App\Platform\System\Http\Controllers\HealthController;
use App\Platform\Tenancy\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

/*
| Every route here is served under /api/v1.
| Module routes are loaded from app/Modules/<Module>/routes.php as modules are built.
*/

// Belongs to no tenant: answered on every host.
Route::get('/health', HealthController::class)->name('health');

// Everything below is resolved to a workspace from the request host.
Route::middleware('tenant')->group(function () {
    Route::get('/workspace', WorkspaceController::class)->name('workspace');
});
