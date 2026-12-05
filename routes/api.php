<?php

use App\Platform\System\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

/*
| Every route here is served under /api/v1.
| Module routes are loaded from app/Modules/<Module>/routes.php as modules are built.
*/

Route::get('/health', HealthController::class)->name('health');
