<?php

namespace Tests\Support;

use App\Platform\Identity\Contracts\IdentityNotifier;
use App\Platform\Identity\Models\User;

/** Keeps what would have been sent, so tests can read the codes and links. */
class FakeIdentityNotifier implements IdentityNotifier
{
    /** @var array<string, list<string>> */
    public array $codes = [];

    /** @var array<int, list<string>> */
    public array $resetLinks = [];

    /** @var list<int> */
    public array $lockedNotices = [];

    /** @var array<int, array{workspace: string, url: string, hours: ?int}> */
    public array $welcomes = [];

    public function sendOtp(string $mobile, string $code, int $validMinutes, string $purpose = 'sign-in'): void
    {
        $this->codes[$mobile][] = $code;
    }

    public function sendPasswordReset(User $user, string $url, int $validMinutes): void
    {
        $this->resetLinks[$user->id][] = $url;
    }

    public function sendLockedNotice(User $user, int $minutes): void
    {
        $this->lockedNotices[] = $user->id;
    }

    public function sendWelcome(User $user, string $workspace, string $url, ?int $validHours): void
    {
        $this->welcomes[$user->id] = ['workspace' => $workspace, 'url' => $url, 'hours' => $validHours];
    }

    /** @var array<int, array{school: string, url: string, hours: ?int}> */
    public array $invitations = [];

    public function sendInvitation(User $user, string $school, string $url, ?int $validHours): void
    {
        $this->invitations[$user->id] = ['school' => $school, 'url' => $url, 'hours' => $validHours];
    }

    public function lastCode(string $mobile): ?string
    {
        $codes = $this->codes[$mobile] ?? [];

        return $codes === [] ? null : $codes[array_key_last($codes)];
    }

    public function lastResetToken(User $user): ?string
    {
        $links = $this->resetLinks[$user->id] ?? [];

        if ($links === []) {
            return null;
        }

        parse_str((string) parse_url($links[array_key_last($links)], PHP_URL_QUERY), $query);

        return isset($query['token']) && is_string($query['token']) ? $query['token'] : null;
    }
}
