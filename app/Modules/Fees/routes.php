<?php

use App\Modules\Fees\Http\Controllers\FeeHeadController;
use Illuminate\Support\Facades\Route;

/*
| Fees' routes, served under /api/v1. The provider loads this file under `module:fees` (decision 80).
*/

Route::middleware(['tenant', 'auth:sanctum', 'member'])->prefix('fees')->name('fees.')->group(function () {
    // Fee groups and heads (decision 111).
    Route::get('/heads', [FeeHeadController::class, 'index'])->middleware('can:fees.setup.view')->name('heads');
    Route::middleware('can:fees.setup.manage')->group(function () {
        Route::post('/heads', [FeeHeadController::class, 'store'])->name('heads.store');
        Route::post('/heads/usual', [FeeHeadController::class, 'addUsual'])->name('heads.usual');
        Route::put('/heads/{head}', [FeeHeadController::class, 'update'])->name('heads.update');
        Route::post('/heads/{head}/archive', [FeeHeadController::class, 'archive'])->name('heads.archive');
        Route::post('/heads/{head}/restore', [FeeHeadController::class, 'restore'])->name('heads.restore');
        Route::post('/groups', [FeeHeadController::class, 'storeGroup'])->name('groups.store');
        Route::put('/groups/{group}', [FeeHeadController::class, 'updateGroup'])->name('groups.update');
        Route::post('/groups/{group}/archive', [FeeHeadController::class, 'archiveGroup'])->name('groups.archive');
        Route::post('/groups/{group}/restore', [FeeHeadController::class, 'restoreGroup'])->name('groups.restore');
    });
});
