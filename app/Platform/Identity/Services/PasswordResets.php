<?php

namespace App\Platform\Identity\Services;

use App\Platform\Identity\Contracts\IdentityNotifier;
use App\Platform\Identity\Models\User;

/**
 * Single-use password reset links, valid for 30 minutes (72 hours for a first password). A reset signs the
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

        $this->notifier->sendPasswordReset($user, self::address($host, '/reset-password?token='.$token), $minutes);
    }

    /**
     * Welcome someone to a new workspace (decision 74). A person with no password yet gets a
     * link to set one, valid for longer than a reset; anyone else gets the sign-in address.
     */
    public function sendWelcome(User $user, string $host, string $workspace): void
    {
        if ($user->hasPassword()) {
            $this->notifier->sendWelcome($user, $workspace, self::address($host, '/sign-in'), null);

            return;
        }

        $hours = (int) config('identity.password.welcome_hours');
        $token = $this->tickets->issue(self::TICKET, ['user_id' => $user->id], $hours * 3600);

        $this->notifier->sendWelcome($user, $workspace, self::address($host, '/reset-password?welcome=1&token='.$token), $hours);
    }

    /**
     * Invite a member of staff a school gave a sign-in (decision 103): a link to choose a first
     * password, valid as long as a welcome's, or the school's sign-in page if they have one.
     */
    public function sendInvitation(User $user, string $host, string $school): void
    {
        if ($user->hasPassword()) {
            $this->notifier->sendInvitation($user, $school, self::address($host, '/sign-in'), null);

            return;
        }

        $hours = (int) config('identity.password.welcome_hours');
        $token = $this->tickets->issue(self::TICKET, ['user_id' => $user->id], $hours * 3600);

        $this->notifier->sendInvitation($user, $school, self::address($host, '/reset-password?welcome=1&token='.$token), $hours);
    }

    private static function address(string $host, string $path): string
    {
        return request()->getScheme().'://'.$host.(in_array(request()->getPort(), [80, 443], true) ? '' : ':'.request()->getPort()).$path;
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
