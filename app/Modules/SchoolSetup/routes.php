<?php

use App\Modules\SchoolSetup\Http\Controllers\LegalEntityController;
use App\Modules\SchoolSetup\Http\Controllers\SchoolProfileController;
use Illuminate\Support\Facades\Route;

/*
| School setup's routes, served under /api/v1. The provider loads this file under
| `module:school_setup` (decision 80).
*/

Route::middleware('tenant')->group(function () {
    // The school's own profile and branding (decision 78).
    Route::middleware(['auth:sanctum', 'member'])->prefix('school')->name('school.')->group(function () {
        Route::get('/profile', [SchoolProfileController::class, 'show'])->middleware('can:school.profile.view')->name('profile.show');
        Route::middleware('can:school.profile.edit')->group(function () {
            Route::put('/profile', [SchoolProfileController::class, 'update'])->name('profile.update');
            Route::put('/branding', [SchoolProfileController::class, 'branding'])->name('branding.update');
        });
    });

    // The organization's legal entities and bank accounts (decision 79), at any of its addresses.
    Route::middleware(['auth:sanctum', 'member'])->name('legal-entities.')->group(function () {
        Route::get('/legal-entities', [LegalEntityController::class, 'index'])->middleware('can:school.legal_entity.view')->name('index');
        Route::middleware('can:school.legal_entity.manage')->group(function () {
            Route::post('/legal-entities', [LegalEntityController::class, 'store'])->name('store');
            Route::put('/legal-entities/{entity}', [LegalEntityController::class, 'update'])->name('update');
        });
        Route::middleware(['can:school.bank_account.manage', 'throttle:10,1'])->group(function () {
            Route::post('/legal-entities/{entity}/bank-accounts', [LegalEntityController::class, 'storeAccount'])->name('bank-accounts.store');
            Route::put('/bank-accounts/{account}', [LegalEntityController::class, 'updateAccount'])->name('bank-accounts.update');
        });
    });
});
