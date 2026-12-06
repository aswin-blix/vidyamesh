<?php

use App\Modules\SchoolSetup\Http\Controllers\AcademicYearController;
use App\Modules\SchoolSetup\Http\Controllers\BatchController;
use App\Modules\SchoolSetup\Http\Controllers\CalendarController;
use App\Modules\SchoolSetup\Http\Controllers\ClassSubjectController;
use App\Modules\SchoolSetup\Http\Controllers\LegalEntityController;
use App\Modules\SchoolSetup\Http\Controllers\SchoolProfileController;
use App\Modules\SchoolSetup\Http\Controllers\SectionController;
use App\Modules\SchoolSetup\Http\Controllers\SetupController;
use App\Modules\SchoolSetup\Http\Controllers\StructureController;
use App\Modules\SchoolSetup\Structure\StructureLists;
use App\Modules\SchoolSetup\Structure\UsualItems;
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

    // The school's academic years and terms (decision 81).
    Route::middleware(['auth:sanctum', 'member'])->prefix('academic-years')->name('academic-years.')->group(function () {
        Route::get('/', [AcademicYearController::class, 'index'])->middleware('can:school.academic_year.view')->name('index');
        Route::middleware('can:school.academic_year.manage')->group(function () {
            Route::post('/', [AcademicYearController::class, 'store'])->name('store');
            Route::put('/{year}', [AcademicYearController::class, 'update'])->name('update');
            Route::post('/{year}/activate', [AcademicYearController::class, 'activate'])->name('activate');
            Route::post('/{year}/make-current', [AcademicYearController::class, 'makeCurrent'])->name('make-current');
        });
        Route::post('/{year}/close', [AcademicYearController::class, 'close'])->middleware('can:school.academic_year.close')->name('close');
    });

    // The school's structure lists: classes, streams, shifts, houses and rooms (decision 85).
    Route::middleware(['auth:sanctum', 'member'])->prefix('structure')->name('structure.')->group(function () {
        Route::middleware('can:school.structure.manage')->group(function () {
            Route::post('/classes/presets', [StructureController::class, 'presets'])->name('classes.presets');
            Route::post('/rooms/numbered', [StructureController::class, 'numberedRooms'])->name('rooms.numbered');
            Route::post('/{list}/usual', [StructureController::class, 'usual'])->whereIn('list', UsualItems::lists())->name('usual');
        });
        Route::get('/{list}', [StructureController::class, 'index'])->middleware('can:school.structure.view')->name('index');
        Route::middleware('can:school.structure.manage')->group(function () {
            Route::post('/{list}', [StructureController::class, 'store'])->name('store');
            Route::put('/{list}/{item}', [StructureController::class, 'update'])->name('update');
        });
        Route::middleware('can:school.structure.archive')->group(function () {
            Route::post('/{list}/{item}/archive', [StructureController::class, 'archive'])->name('archive');
            Route::post('/{list}/{item}/restore', [StructureController::class, 'restore'])->name('restore');
        });
    })->whereIn('list', StructureLists::keys());

    // The sections of each academic year (decision 85).
    Route::middleware(['auth:sanctum', 'member'])->name('sections.')->group(function () {
        Route::get('/sections', [SectionController::class, 'index'])->middleware('can:school.structure.view')->name('index');
        Route::middleware('can:school.structure.manage')->group(function () {
            Route::post('/academic-years/{year}/sections', [SectionController::class, 'store'])->name('store');
            Route::post('/academic-years/{year}/sections/copy', [SectionController::class, 'copy'])->name('copy');
            Route::put('/sections/{section}', [SectionController::class, 'update'])->name('update');
        });
        Route::middleware('can:school.structure.archive')->group(function () {
            Route::post('/sections/{section}/archive', [SectionController::class, 'archive'])->name('archive');
            Route::post('/sections/{section}/restore', [SectionController::class, 'restore'])->name('restore');
        });
    });

    // The subjects of each class in a year (decision 85).
    Route::middleware(['auth:sanctum', 'member'])->name('class-subjects.')->group(function () {
        Route::get('/class-subjects', [ClassSubjectController::class, 'index'])->middleware('can:school.structure.view')->name('index');
        Route::middleware('can:school.structure.manage')->group(function () {
            Route::put('/academic-years/{year}/class-subjects', [ClassSubjectController::class, 'update'])->name('update');
            Route::post('/academic-years/{year}/class-subjects/copy', [ClassSubjectController::class, 'copy'])->name('copy');
            Route::post('/academic-years/{year}/class-subjects/cbse-plan', [ClassSubjectController::class, 'cbsePlan'])->name('cbse-plan');
        });
    });

    // The batches of each academic year (decision 85).
    Route::middleware(['auth:sanctum', 'member'])->name('batches.')->group(function () {
        Route::get('/batches', [BatchController::class, 'index'])->middleware('can:school.structure.view')->name('index');
        Route::middleware('can:school.structure.manage')->group(function () {
            Route::post('/academic-years/{year}/batches', [BatchController::class, 'store'])->name('store');
            Route::post('/academic-years/{year}/batches/copy', [BatchController::class, 'copy'])->name('copy');
            Route::put('/batches/{batch}', [BatchController::class, 'update'])->name('update');
        });
        Route::middleware('can:school.structure.archive')->group(function () {
            Route::post('/batches/{batch}/archive', [BatchController::class, 'archive'])->name('archive');
            Route::post('/batches/{batch}/restore', [BatchController::class, 'restore'])->name('restore');
        });
    });

    // The school calendar of each academic year (decision 89).
    Route::middleware(['auth:sanctum', 'member'])->name('calendar.')->group(function () {
        Route::get('/calendar', [CalendarController::class, 'index'])->middleware('can:school.calendar.view')->name('index');
        Route::middleware('can:school.calendar.manage')->group(function () {
            Route::put('/academic-years/{year}/weekly-offs', [CalendarController::class, 'weeklyOffs'])->name('weekly-offs');
            Route::post('/academic-years/{year}/calendar', [CalendarController::class, 'store'])->name('store');
            Route::post('/academic-years/{year}/calendar/usual-holidays', [CalendarController::class, 'usualHolidays'])->name('usual-holidays');
            Route::put('/calendar/{entry}', [CalendarController::class, 'update'])->name('update');
        });
        Route::post('/calendar/{entry}/cancel', [CalendarController::class, 'cancel'])->middleware('can:school.calendar.cancel')->name('cancel');
    });

    // The setup wizard (decision 82). Each step checks its own permissions as well.
    Route::middleware(['auth:sanctum', 'member', 'can:school.profile.edit'])->prefix('setup')->name('setup.')->group(function () {
        Route::get('/', [SetupController::class, 'index'])->name('index');
        Route::post('/steps/{step}/complete', [SetupController::class, 'complete'])->name('steps.complete');
    });
});
