<?php

namespace App\Platform\Messaging\Realtime;

use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Support\TenantCache;
use App\Platform\Tenancy\Tenancy;

/**
 * A person's private live channel in one school (decision 68): `school.{school}.user.{user}`,
 * with public IDs. Only that person, signed in at that school, may listen to it.
 */
final class PersonalChannel
{
    public const PATTERN = 'school.{school}.user.{user}';

    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly UserDirectory $users,
        private readonly TenantCache $cache,
    ) {}

    /** This person's channel in the current school, or null outside a school. */
    public function for(int $userId): ?string
    {
        $school = $this->schoolUlid();
        $user = $this->users->find($userId);

        return $school === null || $user === null ? null : "school.{$school}.user.{$user->ulid}";
    }

    /** Whether the signed-in person may listen to the channel named with these public IDs. */
    public function allows(string $schoolUlid, string $userUlid): bool
    {
        $context = $this->tenancy->current();

        if ($context === null || ! $context->isSchool() || $context->userId === null) {
            return false;
        }

        return $schoolUlid === $this->schoolUlid() && $userUlid === $this->users->find($context->userId)?->ulid;
    }

    private function schoolUlid(): ?string
    {
        $context = $this->tenancy->current();

        if ($context === null || ! $context->isSchool()) {
            return null;
        }

        return $this->cache->remember('school-ulid', 86400, fn () => School::query()->whereKey($context->schoolId)->value('ulid'));
    }
}
