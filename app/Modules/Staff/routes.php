<?php

use App\Modules\Staff\Http\Controllers\AllocationController;
use App\Modules\Staff\Http\Controllers\StaffController;
use App\Modules\Staff\Http\Controllers\StaffListController;
use App\Modules\Staff\Http\Controllers\StaffRecordsController;
use App\Modules\Staff\Http\Controllers\StaffSignInController;
use App\Modules\Staff\Models\Staff;
use Illuminate\Support\Facades\Route;

/*
| Staff routes, served under /api/v1. The provider loads this file under `module:staff`
| (decision 80).
*/

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function () {
    // Settings → Departments and designations (decision 100).
    Route::prefix('staff-lists/{list}')->whereIn('list', ['departments', 'designations'])->name('staff-lists.')->group(function () {
        Route::get('/', [StaffListController::class, 'index'])->middleware('can:staff.profile.view')->name('index');
        Route::middleware('can:staff.department.manage')->group(function () {
            Route::post('/', [StaffListController::class, 'store'])->name('store');
            Route::post('/usual', [StaffListController::class, 'usual'])->name('usual');
            Route::put('/{item}', [StaffListController::class, 'update'])->name('update');
            Route::post('/{item}/archive', [StaffListController::class, 'archive'])->name('archive');
            Route::post('/{item}/restore', [StaffListController::class, 'restore'])->name('restore');
        });
    });

    // Class teachers and subjects (decision 102): before `staff/{staff}` takes these words.
    Route::prefix('teaching')->name('teaching.')->group(function () {
        Route::get('/', [AllocationController::class, 'index'])->middleware('can:staff.profile.view')->name('index');
        Route::get('/workload', [AllocationController::class, 'workload'])->middleware('can:staff.profile.view')->name('workload');
        Route::middleware('can:staff.allocation.manage')->group(function () {
            Route::put('/sections/{section}', [AllocationController::class, 'section'])->name('sections');
            Route::put('/batches/{batch}', [AllocationController::class, 'batch'])->name('batches');
            Route::post('/copy', [AllocationController::class, 'copy'])->name('copy');
        });
    });

    Route::prefix('staff')->name('staff.')->group(function () {
        // The list and a member's page are open to the directory too, and give it less.
        Route::get('/', [StaffController::class, 'index'])->can('viewAny', Staff::class)->name('index');
        Route::get('/choices', [StaffController::class, 'choices'])->can('viewAny', Staff::class)->name('choices');
        Route::post('/', [StaffController::class, 'store'])->middleware('can:staff.profile.create')->name('store');
        // The signed-in person's own record (decision 103): every member of staff, no permission.
        Route::get('/mine', [StaffController::class, 'mine'])->name('mine');
        // Their sign-in (decision 103).
        Route::get('/{staff}/sign-in', [StaffSignInController::class, 'show'])->middleware('can:staff.profile.view')->name('sign-in.show');
        Route::middleware('can:access.role.manage')->group(function () {
            Route::post('/{staff}/sign-in', [StaffSignInController::class, 'give'])->name('sign-in.give');
            Route::post('/{staff}/sign-in/invite', [StaffSignInController::class, 'resend'])->name('sign-in.invite');
            Route::post('/{staff}/sign-in/end', [StaffSignInController::class, 'end'])->name('sign-in.end');
        });
        // Qualifications and documents (decision 101), before `/{staff}` takes these words.
        Route::post('/{kind}/{record}/verify', [StaffRecordsController::class, 'verify'])->whereIn('kind', ['qualifications', 'documents'])->middleware('can:staff.profile.edit')->name('records.verify');
        Route::post('/{kind}/{record}/remove', [StaffRecordsController::class, 'remove'])->whereIn('kind', ['qualifications', 'documents'])->middleware('can:staff.profile.edit')->name('records.remove');
        Route::get('/{staff}/records', [StaffRecordsController::class, 'index'])->middleware('can:staff.profile.view')->name('records.index');
        Route::post('/{staff}/qualifications', [StaffRecordsController::class, 'addQualification'])->middleware('can:staff.profile.edit')->name('qualifications.store');
        Route::post('/{staff}/documents', [StaffRecordsController::class, 'addDocument'])->middleware('can:staff.profile.edit')->name('documents.store');
        // PAN and bank account: shown whole only on request, each showing logged; changed with the password.
        Route::get('/{staff}/financial', [StaffRecordsController::class, 'financial'])->middleware('can:staff.bank.view')->name('financial.show');
        Route::put('/{staff}/financial', [StaffRecordsController::class, 'saveFinancial'])->middleware('can:staff.bank.view')->name('financial.update');

        Route::get('/{staff}', [StaffController::class, 'show'])->can('viewAny', Staff::class)->name('show');
        Route::put('/{staff}', [StaffController::class, 'update'])->middleware('can:staff.profile.edit')->name('update');
        Route::post('/{staff}/relieve', [StaffController::class, 'relieve'])->middleware('can:staff.profile.relieve')->name('relieve');
    });
});
