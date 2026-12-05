<?php

return [
    // clamav on every server; skip (no scan, every file clean) only in local and testing (decision 59).
    'scanner' => env('FILES_SCANNER', 'clamav'),

    'clamav' => [
        'host' => env('CLAMAV_HOST', '127.0.0.1'),
        'port' => (int) env('CLAMAV_PORT', 3310),
    ],

    // Addresses allowed to upload straight to the bucket from the browser (bucket CORS rules,
    // applied by `php artisan files:prepare-bucket`). Schools' own addresses are matched by the wildcard.
    'upload_origins' => array_values(array_filter(explode(',', (string) env(
        'FILES_UPLOAD_ORIGINS',
        'http://*.'.env('TENANCY_BASE_DOMAIN', 'vidyamesh.localhost').':8000',
    )))),
];
