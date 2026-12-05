<?php

use App\Platform\Identity\Store\AccessToken;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;
use Laravel\Sanctum\Sanctum;

return [

    /*
    | Each school's web app and API share one host, so the only "first-party"
    | origin is the host being asked. The placeholder stands for that host;
    | there is no static list.
    */
    'stateful' => [Sanctum::$currentRequestHostPlaceholder],

    'guard' => ['web'],

    // Mobile tokens last 90 days and are renewed on use (see AccessToken).
    'expiration' => null,

    'token_prefix' => 'vm_',

    'middleware' => [
        'authenticate_session' => AuthenticateSession::class,
        'encrypt_cookies' => EncryptCookies::class,
        'validate_csrf_token' => ValidateCsrfToken::class,
    ],

    'personal_access_token_model' => AccessToken::class,

];
