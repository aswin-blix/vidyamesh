<?php

use Illuminate\Support\Facades\Route;

// A route with no permission, such as a parent's own page: only the module's gate guards it.
Route::middleware(['tenant', 'auth:sanctum', 'member'])->get('/probe/ping', fn () => response()->json(['data' => 'pong']));

// A route behind a permission of the module, with a bound ID: the switch answers before both.
Route::middleware(['tenant', 'auth:sanctum', 'member', 'can:audit.log.view'])->get('/probe/notes/{note}', fn (string $note) => response()->json(['data' => $note]));
