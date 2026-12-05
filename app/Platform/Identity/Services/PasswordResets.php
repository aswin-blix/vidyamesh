<?php

namespace App\Platform\Identity\Services;

use App\Platform\Identity\Contracts\IdentityNotifier;
use App\Platform\Identity\Models\User;

/**
 * Single-use password reset links, valid for 30 minutes. A reset signs the
 * person out everywhere.
 */
final class PasswordResets
{
    private const TICKET = 'reset';

    public function __construct(
        private readonly SignInTickets $tickets,
        private readonly IdentityNotifier $notifier,
    ) {}

    public function send(User $user, string $host): void
    {
        $minutes = (int) config('identity.password.reset_minutes');
        $token = $this->tickets->issue(self::TICKET, ['user_id' => $user->id], $minutes * 60);

        $url = request()->getScheme().'://'.$host.(in_array(request()->getPort(), [80, 443], true) ? '' : ':'.request()->getPort())
            .'/reset-password?token='.$token;

        $this->notifier->sendPasswordReset($user, $url, $minutes);
    }

    /** The user the token was issued to, without using the token up. */
    public function userIdFor(string $token): ?int
    {
        $data = $this->tickets->peek(self::TICKET, $token);

        return isset($data['user_id']) ? (int) $data['user_id'] : null;
    }

    public function consume(string $token): void
    {
        $this->tickets->forget(self::TICKET, $token);
    }
}
