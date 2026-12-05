<?php

return [
    'mobile_invalid' => 'Enter a 10-digit Indian mobile number.',
    'failed' => 'These details do not match our records.',
    'locked' => 'Too many wrong attempts. Try again in :minutes minutes.',
    'code_invalid' => 'This code is wrong or has expired.',
    'throttled' => 'Please wait :seconds seconds before asking for another code.',
    'otp_sent' => 'If this number is registered, a code has been sent.',
    'reset_sent' => 'If these details are registered, a reset link has been sent.',
    'reset_invalid' => 'This reset link is wrong or has expired. Ask for a new one.',
    'no_access' => 'You do not have access to this school.',
    'account_disabled' => 'This account has been disabled.',
    'two_factor_required' => 'Set up two-step sign-in to continue.',
    'two_factor_required_by_role' => 'Your school requires two-step sign-in for your role. Set it up to continue.',
    'two_factor_not_enabled' => 'Two-step sign-in is not turned on.',
    'two_factor_already_enabled' => 'Two-step sign-in is already turned on.',
    'password_wrong' => 'The password is wrong.',
    'handoff_invalid' => 'This link is wrong or has expired. Switch school again.',
    'password' => [
        'common' => 'This password is too common. Choose another.',
        'same_as_login' => 'The password must not contain your mobile number, email, or name.',
    ],
    'sms' => [
        'otp' => ':code is your Vidyamesh sign-in code. It is valid for :minutes minutes. Do not share it with anyone.',
        'reset' => 'Reset your Vidyamesh password: :url (valid for :minutes minutes).',
        'locked' => 'Your Vidyamesh sign-in is locked for :minutes minutes after too many wrong attempts.',
    ],
    'mail' => [
        'greeting' => 'Hello :name,',
        'reset_subject' => 'Reset your Vidyamesh password',
        'reset_line' => 'Use this link to set a new password. It is valid for :minutes minutes and works once.',
        'reset_ignore' => 'If you did not ask for this, you can ignore this email. Your password has not changed.',
        'locked_subject' => 'Your Vidyamesh sign-in is locked',
        'locked_line' => 'Your sign-in was locked for :minutes minutes after too many wrong attempts.',
        'locked_action' => 'If this was not you, reset your password and tell your school administrator.',
    ],
];
