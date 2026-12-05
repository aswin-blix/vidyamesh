<?php

use Illuminate\Support\Facades\Route;

/*
| The web app is a Vue single-page application. Every non-API address returns the
| same HTML shell and Vue Router decides which screen to show.
*/

Route::view('/{any?}', 'app')
    ->where('any', '^(?!api(/|$)|sanctum(/|$)).*')
    ->name('spa');
