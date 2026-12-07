<?php

return [
    'not_found' => 'No document with this code was issued by this school.',
    'already_cancelled' => 'This document is already cancelled.',
    'template_too_large' => 'The template is too large. Keep it under 200 KB.',
    'template_error' => 'The template has a mistake on line :line: :message',
    'printout_too_long' => 'That would print :rows rows; one printing takes up to :max. Print a shorter period at a time.',
    'no_default' => 'There is no default template in this language to go back to.',

    'built_in' => [
        'school' => [
            'name' => 'School name',
            'name_local' => 'School name in the local language',
            'address' => 'School address',
            'pin_code' => 'PIN code',
            'phone' => 'School phone',
            'email' => 'School email',
            'affiliation_no' => 'Affiliation number',
            'udise_code' => 'UDISE code',
            'board' => 'Board',
            'city' => 'Town or city',
            'state' => 'State',
            'logo' => 'Logo (use with the image filter)',
            'letterhead' => 'Letterhead (use with the image filter)',
            'signature' => 'Principal\'s signature (use with the image filter)',
            'stamp' => 'School stamp (use with the image filter)',
        ],
        'document' => [
            'number' => 'Document number',
            'date' => 'Date issued',
            'verification_code' => 'Verification code',
            'verification_url' => 'Verification address (use with the qr filter)',
        ],
    ],
    // How the board is printed (decision 78). "Other" prints nothing.
    'boards' => [
        'cbse' => 'CBSE',
        'icse' => 'CISCE',
        'state' => 'State Board',
        'ib' => 'IB',
        'cambridge' => 'Cambridge',
    ],
];
