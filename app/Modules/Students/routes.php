<?php

use App\Modules\Students\Http\Controllers\ClassListController;
use App\Modules\Students\Http\Controllers\EnrollmentController;
use App\Modules\Students\Http\Controllers\PromotionController;
use App\Modules\Students\Http\Controllers\RegisterController;
use App\Modules\Students\Http\Controllers\StudentController;
use App\Modules\Students\Http\Controllers\StudentRecordsController;
use App\Modules\Students\Http\Controllers\StudentStatusController;
use App\Modules\Students\Http\Controllers\TransferCertificateController;
use App\Modules\Students\Models\Student;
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

    // Promotion into the next year, a section at a time, and taking it back (decision 108).
    Route::middleware('can:students.promotion.manage')->prefix('promotion')->name('promotion.')->group(function () {
        Route::get('/', [PromotionController::class, 'index'])->name('index');
        Route::get('/sections/{section}', [PromotionController::class, 'section'])->name('section');
        Route::post('/sections/{section}', [PromotionController::class, 'apply'])->name('apply');
        Route::post('/batches/{batch}/undo', [PromotionController::class, 'undo'])->name('undo');
    });

    // Medical details and documents (decision 95). Each showing of medical details is logged.
    Route::get('/{student}/medical', [StudentRecordsController::class, 'medical'])->middleware('can:students.medical.view')->name('medical.show');
    Route::put('/{student}/medical', [StudentRecordsController::class, 'saveMedical'])->middleware('can:students.medical.edit')->name('medical.update');
    // The full Aadhaar number, where the school keeps it (decision 96). Each showing is logged.
    Route::get('/{student}/aadhaar', [StudentRecordsController::class, 'aadhaar'])->middleware('can:students.aadhaar.view_full')->name('aadhaar.show');
    Route::get('/{student}/documents', [StudentRecordsController::class, 'documents'])->middleware('can:students.profile.view')->name('documents.index');
    Route::post('/{student}/documents', [StudentRecordsController::class, 'addDocument'])->middleware('can:students.profile.edit')->name('documents.store');
    Route::post('/documents/{document}/verify', [StudentRecordsController::class, 'verifyDocument'])->middleware('can:students.profile.edit')->name('documents.verify');
    Route::post('/documents/{document}/remove', [StudentRecordsController::class, 'removeDocument'])->middleware('can:students.profile.edit')->name('documents.remove');

    // The list and a student's page are open to the basic view too, and give it less (decision 97).
    Route::get('/', [StudentController::class, 'index'])->can('viewAny', Student::class)->name('index');
    Route::get('/choices', [StudentController::class, 'choices'])->can('viewAny', Student::class)->name('choices');
    Route::get('/export', [StudentController::class, 'export'])->middleware(['can:students.profile.view', 'can:data.export.personal'])->name('export');
    Route::post('/bulk-update', [StudentController::class, 'bulkUpdate'])->middleware('can:students.profile.edit')->name('bulk-update');
    Route::post('/', [StudentController::class, 'store'])->middleware('can:students.profile.create')->name('store');
    // The Admission and Withdrawal Register and the TC register, printed for a period (decision 109).
    Route::get('/registers/admissions', [RegisterController::class, 'admissions'])->middleware('can:students.registers.print')->name('registers.admissions');
    Route::get('/registers/transfer-certificates', [RegisterController::class, 'transferCertificates'])->middleware('can:students.registers.print')->name('registers.tcs');
    // Transfer certificates (decision 107): the register, a student's TCs, asking for one and for its cancellation.
    Route::get('/transfer-certificates', [TransferCertificateController::class, 'index'])->middleware('can:students.tc.view')->name('tc.index');
    Route::post('/transfer-certificates/{certificate}/cancel', [TransferCertificateController::class, 'cancel'])->middleware('can:students.leaving.manage')->name('tc.cancel');
    Route::get('/{student}/transfer-certificates', [TransferCertificateController::class, 'forStudent'])->middleware('can:students.tc.view')->name('tc.student');
    Route::post('/{student}/transfer-certificates', [TransferCertificateController::class, 'store'])->middleware('can:students.leaving.manage')->name('tc.store');
    // Withdrawal, strike-off and re-admission (decision 106).
    Route::post('/{student}/leave', [StudentStatusController::class, 'leave'])->middleware('can:students.leaving.manage')->name('leave');
    Route::post('/{student}/readmit', [StudentStatusController::class, 'readmit'])->middleware('can:students.leaving.manage')->name('readmit');
    Route::get('/{student}', [StudentController::class, 'show'])->can('viewAny', Student::class)->name('show');
    Route::put('/{student}', [StudentController::class, 'update'])->middleware('can:students.profile.edit')->name('update');
});
