<?php

namespace App\Platform\Identity\Store;

use App\Platform\Identity\Enums\LoginEventType;
use App\Platform\Identity\Models\User;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Http\Request;

/** Writes the security record of sign-ins and account changes. */
final class LoginJournal
{
    public function __construct(
        private readonly Request $request,
        private readonly Tenancy $tenancy,
    ) {}

    /** @param array<string, mixed> $details never passwords or codes */
    public function record(LoginEventType $event, ?User $user = null, ?string $login = null, array $details = []): void
    {
        $context = $this->tenancy->current();

        LoginEvent::query()->create([
            'user_id' => $user?->id,
            'organization_id' => $context?->organizationId,
            'school_id' => $context?->schoolId,
            'event' => $event,
            'login' => $login === null ? null : mb_substr($login, 0, 255),
            'ip' => $this->request->ip(),
            'user_agent' => mb_substr((string) $this->request->userAgent(), 0, 500),
            'details' => $details === [] ? null : $details,
            'occurred_at' => now(),
        ]);
    }
}
