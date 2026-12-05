<?php

use App\Platform\Identity\Models\User;

return [

    'defaults' => [
        'guard' => 'web',
        'passwords' => 'users',
    ],

    /*
    | "web" is the browser session. Mobile apps use Sanctum tokens. API routes
    | use the "sanctum" guard, which accepts either.
    */
    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
    ],

    /*
    | Users are global, not tenant-owned, so they are loaded through the
    | platform connection by the "identity" provider (docs/DECISIONS.md, 37).
    */
    'providers' => [
        'users' => [
            'driver' => 'identity',
            'model' => User::class,
        ],
    ],

    'passwords' => [],

    'password_timeout' => 10800,

];
