<?php

use App\Modules\Books\Http\Controllers\AccountController;
use App\Modules\Books\Http\Controllers\BooksController;
use Illuminate\Support\Facades\Route;

/*
| The books' routes, served under /api/v1 (decision 110). The provider loads this file under
| `module:books`, a core module, so they are always open to those with the permission.
*/

Route::middleware(['tenant', 'auth:sanctum', 'member'])->prefix('accounting')->name('accounting.')->group(function () {
    // Each legal entity's books: whether they are set up, their years and months (decision 110).
    Route::get('/books', [BooksController::class, 'index'])->middleware('can:accounting.books.view')->name('books');
    Route::post('/books/{entity}', [BooksController::class, 'setUp'])->middleware('can:accounting.books.manage')->name('books.set-up');
    Route::post('/books/{entity}/years', [BooksController::class, 'addYear'])->middleware('can:accounting.books.manage')->name('books.years');
    Route::post('/periods/{period}/lock', [BooksController::class, 'lock'])->middleware('can:accounting.period.lock')->name('periods.lock');
    // The chart of accounts.
    Route::get('/books/{entity}/accounts', [AccountController::class, 'index'])->middleware('can:accounting.books.view')->name('accounts');
    Route::post('/books/{entity}/accounts', [AccountController::class, 'store'])->middleware('can:accounting.books.manage')->name('accounts.store');
    Route::post('/books/{entity}/bank-accounts', [AccountController::class, 'addBankAccounts'])->middleware('can:accounting.books.manage')->name('accounts.banks');
    Route::put('/accounts/{account}', [AccountController::class, 'update'])->middleware('can:accounting.books.manage')->name('accounts.update');
});
