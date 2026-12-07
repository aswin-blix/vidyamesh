<?php

use App\Modules\Guardians\Http\Controllers\GuardianController;
use App\Modules\Guardians\Http\Controllers\StudentGuardianController;
use Illuminate\Support\Facades\Route;

/*
| Guardians' routes, served under /api/v1. The provider loads this file under `module:guardians`
| (decision 80).
*/

Route::middleware(['tenant', 'auth:sanctum', 'member'])->prefix('guardians')->name('guardians.')->group(function () {
    Route::get('/', [GuardianController::class, 'index'])->middleware('can:guardians.profile.view')->name('index');
    Route::get('/matches', [GuardianController::class, 'matches'])->middleware('can:guardians.profile.create')->name('matches');
    // The controller also lets a class teacher see their own sections' guardians (decision 103).
    Route::get('/students/{student}', [StudentGuardianController::class, 'show'])->name('students.show');
    Route::post('/students/{student}', [StudentGuardianController::class, 'store'])->middleware('can:guardians.profile.create')->name('students.store');
    Route::put('/links/{link}', [StudentGuardianController::class, 'updateLink'])->middleware('can:guardians.profile.edit')->name('links.update');
    Route::post('/links/{link}/end', [StudentGuardianController::class, 'endLink'])->middleware('can:guardians.link.end')->name('links.end');
    // Pickup persons (decision 95).
    Route::post('/students/{student}/pickup', [StudentGuardianController::class, 'addPickup'])->middleware('can:guardians.profile.edit')->name('pickup.store');
    Route::put('/pickup/{person}', [StudentGuardianController::class, 'updatePickup'])->middleware('can:guardians.profile.edit')->name('pickup.update');
    Route::post('/pickup/{person}/remove', [StudentGuardianController::class, 'removePickup'])->middleware('can:guardians.profile.edit')->name('pickup.remove');
    Route::get('/{guardian}', [GuardianController::class, 'show'])->middleware('can:guardians.profile.view')->name('show');
    Route::put('/{guardian}', [GuardianController::class, 'update'])->middleware('can:guardians.profile.edit')->name('update');
});
