<?php

namespace App\Platform\Identity\Enums;

enum LoginEventType: string
{
    case Login = 'login';
    case Failed = 'failed';
    case Locked = 'locked';
    case OtpRequested = 'otp_requested';
    case OtpRefused = 'otp_refused';
    case Logout = 'logout';
    case Switched = 'switch';
    case Handoff = 'handoff';
    case TwoFactorChanged = '2fa_changed';
    case PasswordChanged = 'password_changed';
    case PasswordResetRequested = 'password_reset_requested';
    case DeviceRevoked = 'device_revoked';
    // Vidyamesh support signed in as this person (decision 76).
    case Impersonated = 'impersonated';
}
