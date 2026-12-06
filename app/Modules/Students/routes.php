<?php

use App\Modules\Students\Http\Controllers\ClassListController;
use App\Modules\Students\Http\Controllers\EnrollmentController;
use App\Modules\Students\Http\Controllers\StudentController;
use Illuminate\Support\Facades\Route;

/*
| Students' routes, served under /api/v1. The provider loads this file under `module:students`
| (decision 80).
*/

Route::middleware(['tenant', 'auth:sanctum', 'member'])->prefix('students')->name('students.')->group(function () {
    // The year's class lists (decision 92). Before `/{student}`, which would take these words.
    Route::middleware('can:students.profile.view')->group(function () {
        Route::get('/class-lists', [ClassListController::class, 'index'])->name('class-lists');
        Route::get('/sections/{section}', [ClassListController::class, 'section'])->name('sections.show');
        Route::get('/batches/{batch}', [ClassListController::class, 'batch'])->name('batches.show');
        Route::get('/enrollments/{enrollment}', [EnrollmentController::class, 'show'])->name('enrollments.show');
    });
    Route::middleware('can:students.enrollment.edit')->group(function () {
        Route::post('/sections/{section}/roll', [ClassListController::class, 'numberRoll'])->name('sections.roll');
        Route::post('/sections/{section}/houses', [ClassListController::class, 'fillHouses'])->name('sections.houses');
        Route::put('/sections/{section}/choices', [ClassListController::class, 'saveChoices'])->name('sections.choices');
        Route::post('/batches/{batch}/members', [ClassListController::class, 'addMembers'])->name('batches.members.add');
        Route::post('/batches/{batch}/takers', [ClassListController::class, 'addTakers'])->name('batches.takers');
        Route::delete('/batches/{batch}/members/{enrollment}', [ClassListController::class, 'removeMember'])->name('batches.members.remove');
        Route::put('/enrollments/{enrollment}', [EnrollmentController::class, 'update'])->name('enrollments.update');
        Route::post('/enrollments/{enrollment}/move', [EnrollmentController::class, 'move'])->name('enrollments.move');
    });

    Route::get('/', [StudentController::class, 'index'])->middleware('can:students.profile.view')->name('index');
    Route::get('/choices', [StudentController::class, 'choices'])->middleware('can:students.profile.view')->name('choices');
    Route::post('/', [StudentController::class, 'store'])->middleware('can:students.profile.create')->name('store');
    Route::get('/{student}', [StudentController::class, 'show'])->middleware('can:students.profile.view')->name('show');
    Route::put('/{student}', [StudentController::class, 'update'])->middleware('can:students.profile.edit')->name('update');
});
