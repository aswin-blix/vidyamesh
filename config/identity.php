<?php

return [

    'password' => [
        'min_length' => 10,
        'reset_minutes' => 30,
        // A first password, set from the welcome email of a new workspace (decision 74).
        'welcome_hours' => 72,
    ],

    // Wrong passwords or codes before a login is locked, and for how long.
    'lockout' => [
        'attempts' => 5,
        'minutes' => 15,
    ],

    // Sign-in requests per minute from one IP address. Raised only for the browser tests,
    // which sign in many people from one address.
    'sign_in_per_minute' => (int) env('IDENTITY_SIGN_IN_PER_MINUTE', 30),

    'otp' => [
        'digits' => 6,
        'minutes' => 5,
        'attempts' => 5,
        'resend_seconds' => 30,
        'per_number_per_hour' => 5,
        'per_ip_per_hour' => 20,
        // A cap per school per day protects against SMS pumping fraud.
        'per_tenant_per_day' => env('OTP_TENANT_DAILY_CAP', 2000),
    ],

    'two_factor' => [
        'challenge_minutes' => 5,
        'recovery_codes' => 8,
    ],

    'handoff_seconds' => 30,

    'token_days' => 90,

    // The address the mobile app talks to: {app_subdomain}.{tenancy.base_domain}
    'app_subdomain' => 'app',

    // A device's "last seen" is written at most this often.
    'device_touch_minutes' => 5,

];
