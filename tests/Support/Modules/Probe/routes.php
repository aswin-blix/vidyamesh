<?php

use Illuminate\Support\Facades\Route;

// A route with no permission, such as a parent's own page: only the module's gate guards it.
Route::middleware(['tenant', 'auth:sanctum', 'member'])->get('/probe/ping', fn () => response()->json(['data' => 'pong']));
