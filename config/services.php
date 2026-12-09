<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Push notifications (decision 67): the Firebase service account key file, kept out of the repository.
    'fcm' => [
        'credentials' => env('FCM_CREDENTIALS'),
    ],

    // Payment gateways (decision 124). Each school's own keys are stored with its gateway account;
    // here are only the provider's address and whether the stand-in that takes no money may be used.
    'razorpay' => [
        'base_url' => env('RAZORPAY_BASE_URL', 'https://api.razorpay.com/v1'),
    ],
    'gateway' => [
        'fake_allowed' => (bool) env('GATEWAY_FAKE_ALLOWED', env('APP_ENV', 'production') !== 'production'),
    ],

];
