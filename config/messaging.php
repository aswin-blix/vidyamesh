<?php

/*
| The messaging pipeline (docs/architecture/11, section 7; decision 65).
| School settings (Phase 1b M4) and plans (M3) replace the defaults here.
*/

return [
    // After in-app and push, which are always sent: the channels tried in turn, per category.
    'channel_order' => [
        'transactional' => ['whatsapp', 'sms', 'email'],
        'service' => ['whatsapp', 'sms', 'email'],
        'promotional' => ['email'],
    ],

    // An emergency goes to every channel at once.
    'emergency_channels' => ['whatsapp', 'sms', 'voice', 'email'],

    // When nobody has said otherwise, nothing that is not urgent is sent between these times (IST).
    'quiet_hours' => ['from' => '21:00', 'to' => '07:00'],

    // Minutes to wait for a delivery receipt before trying the next channel.
    'receipt_wait_minutes' => ['whatsapp' => 15, 'sms' => 30, 'voice' => 10, 'email' => 0],

    // The same template to the same person about the same record is not sent twice within this time.
    'dedupe_minutes' => 10,

    // Rupees per unit, until plans set prices. One SMS unit is 160 characters (70 in Tamil or Hindi).
    'prices' => ['sms' => '0.25', 'whatsapp' => '0.80', 'voice' => '1.20'],

    // The driver for each channel. SMS, WhatsApp and voice have only the fake driver until a
    // provider is chosen (docs/architecture/19); it is refused in production.
    'drivers' => [
        'sms' => env('MESSAGING_SMS_DRIVER', 'fake'),
        'whatsapp' => env('MESSAGING_WHATSAPP_DRIVER', 'fake'),
        'voice' => env('MESSAGING_VOICE_DRIVER', 'fake'),
        // 'fcm' once a Firebase project exists (FCM_CREDENTIALS in config/services.php).
        'push' => env('MESSAGING_PUSH_DRIVER', 'fake'),
    ],

    // Sending is throttled per channel (messages per minute).
    'throttle_per_minute' => ['sms' => 600, 'whatsapp' => 600, 'voice' => 60, 'email' => 300, 'push' => 1200],
];
