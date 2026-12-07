<?php

namespace App\Platform\Identity\Contracts;

use App\Platform\Identity\Models\User;

/**
 * Delivers the messages sign-in depends on, through the channel drivers but not the
 * school messaging pipeline (docs/DECISIONS.md, decision 66).
 */
interface IdentityNotifier
{
    /** $purpose: sign-in, or sign-up for the public sign-up's mobile check (decision 74). */
    public function sendOtp(string $mobile, string $code, int $validMinutes, string $purpose = 'sign-in'): void;

    public function sendPasswordReset(User $user, string $url, int $validMinutes): void;

    public function sendLockedNotice(User $user, int $minutes): void;

    /**
     * A new workspace is ready for this person (decision 74). With $validHours, $url sets a
     * first password; without, it is the sign-in page.
     */
    public function sendWelcome(User $user, string $workspace, string $url, ?int $validHours): void;

    /**
     * A school gave this person a sign-in as a member of its staff (decision 103). With
     * $validHours, $url sets a first password; without, it is the school's sign-in page.
     */
    public function sendInvitation(User $user, string $school, string $url, ?int $validHours): void;
}
