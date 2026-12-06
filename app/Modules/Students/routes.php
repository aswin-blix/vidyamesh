<?php

use App\Modules\Students\Http\Controllers\StudentController;
use Illuminate\Support\Facades\Route;

/*
| Students' routes, served under /api/v1. The provider loads this file under `module:students`
| (decision 80).
*/

Route::middleware(['tenant', 'auth:sanctum', 'member'])->prefix('students')->name('students.')->group(function () {
    Route::get('/', [StudentController::class, 'index'])->middleware('can:students.profile.view')->name('index');
    Route::get('/choices', [StudentController::class, 'choices'])->middleware('can:students.profile.view')->name('choices');
    Route::post('/', [StudentController::class, 'store'])->middleware('can:students.profile.create')->name('store');
    Route::get('/{student}', [StudentController::class, 'show'])->middleware('can:students.profile.view')->name('show');
    Route::put('/{student}', [StudentController::class, 'update'])->middleware('can:students.profile.edit')->name('update');
});
