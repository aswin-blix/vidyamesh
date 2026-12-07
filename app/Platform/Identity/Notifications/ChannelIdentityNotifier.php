<?php

namespace App\Platform\Identity\Notifications;

use App\Platform\Identity\Contracts\IdentityNotifier;
use App\Platform\Identity\Models\User;
use App\Platform\Messaging\ChannelDrivers;
use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\OutgoingMessage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Sign-in messages (decision 66): email through the mailer, text messages through the SMS
 * channel driver. Not school messages, so no template rows, wallet or log; the platform pays.
 */
final class ChannelIdentityNotifier implements IdentityNotifier
{
    public function __construct(private readonly ChannelDrivers $drivers) {}

    public function sendOtp(string $mobile, string $code, int $validMinutes, string $purpose = 'sign-in'): void
    {
        $this->text($mobile, __($purpose === 'sign-up' ? 'auth.sms.signup_otp' : 'auth.sms.otp', ['code' => $code, 'minutes' => $validMinutes]));
    }

    public function sendPasswordReset(User $user, string $url, int $validMinutes): void
    {
        if ($user->email !== null) {
            Mail::to($user->email)->send(new PasswordResetMail($user->name, $url, $validMinutes));

            return;
        }

        $this->text((string) $user->mobile, __('auth.sms.reset', ['url' => $url, 'minutes' => $validMinutes]), $user->locale);
    }

    public function sendLockedNotice(User $user, int $minutes): void
    {
        if ($user->email !== null) {
            Mail::to($user->email)->send(new AccountLockedMail($user->name, $minutes));

            return;
        }

        $this->text((string) $user->mobile, __('auth.sms.locked', ['minutes' => $minutes]), $user->locale);
    }

    public function sendWelcome(User $user, string $workspace, string $url, ?int $validHours): void
    {
        if ($user->email !== null) {
            Mail::to($user->email)->send(new WelcomeMail($user->name, $workspace, $url, $validHours));

            return;
        }

        $this->text((string) $user->mobile, __('auth.sms.welcome', ['workspace' => $workspace, 'url' => $url]), $user->locale);
    }

    public function sendInvitation(User $user, string $school, string $url, ?int $validHours): void
    {
        if ($user->email !== null) {
            Mail::to($user->email)->send(new InvitationMail($user->name, $school, $url, $validHours));

            return;
        }

        $this->text((string) $user->mobile, __('auth.sms.invitation', ['school' => $school, 'url' => $url]), $user->locale);
    }

    private function text(string $mobile, string $body, string $language = 'en'): void
    {
        $result = $this->drivers->for(Channel::Sms)->send(new OutgoingMessage((string) Str::ulid(), Channel::Sms, $mobile, null, $body, $language));

        if (! $result->accepted) {
            Log::warning('A sign-in text message was not accepted.', ['to' => substr($mobile, 0, 5).'XXXXX', 'error' => $result->error]);
        }
    }
}
