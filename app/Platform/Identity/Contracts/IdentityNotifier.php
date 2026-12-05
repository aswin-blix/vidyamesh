<?php

namespace App\Platform\Identity\Contracts;

use App\Platform\Identity\Models\User;

/**
 * Delivers the messages sign-in depends on, through the channel drivers but not the
 * school messaging pipeline (docs/DECISIONS.md, decision 66).
 */
interface IdentityNotifier
{
    public function sendOtp(string $mobile, string $code, int $validMinutes): void;

    public function sendPasswordReset(User $user, string $url, int $validMinutes): void;

    public function sendLockedNotice(User $user, int $minutes): void;
}
