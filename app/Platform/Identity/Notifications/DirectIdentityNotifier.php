<?php

namespace App\Platform\Identity\Notifications;

use App\Platform\Identity\Contracts\IdentityNotifier;
use App\Platform\Identity\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Sends email for real. There is no SMS provider yet, so a text message is
 * written to the log, and its content only in debug mode. Replaced by the
 * messaging pipeline in Phase 1b.
 */
final class DirectIdentityNotifier implements IdentityNotifier
{
    public function sendOtp(string $mobile, string $code, int $validMinutes): void
    {
        $this->text($mobile, __('auth.sms.otp', ['code' => $code, 'minutes' => $validMinutes]));
    }

    public function sendPasswordReset(User $user, string $url, int $validMinutes): void
    {
        if ($user->email !== null) {
            Mail::to($user->email)->send(new PasswordResetMail($user->name, $url, $validMinutes));

            return;
        }

        $this->text((string) $user->mobile, __('auth.sms.reset', ['url' => $url, 'minutes' => $validMinutes]));
    }

    public function sendLockedNotice(User $user, int $minutes): void
    {
        if ($user->email !== null) {
            Mail::to($user->email)->send(new AccountLockedMail($user->name, $minutes));

            return;
        }

        $this->text((string) $user->mobile, __('auth.sms.locked', ['minutes' => $minutes]));
    }

    private function text(string $mobile, string $message): void
    {
        Log::info('Text message not sent: no SMS provider is configured.', [
            'to' => substr($mobile, 0, 5).'XXXXX'.substr($mobile, -3),
            // Sign-in codes and reset links are shown only on a developer's own machine.
            'message' => app()->environment('local') ? $message : '[hidden outside local development]',
        ]);
    }
}
