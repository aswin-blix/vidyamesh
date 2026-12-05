<?php

namespace App\Platform\Tenancy;

use App\Platform\Tenancy\Enums\ScopeLevel;
use App\Platform\Tenancy\Models\Domain;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Turns a request host into the organization or school it belongs to.
 *
 * This runs before any tenant is known, so it reads through the platform
 * connection. It is one of the few classes outside the Platform Console
 * allowed to (docs/DECISIONS.md, decision 32).
 */
final class DomainResolver
{
    private const CACHE_PREFIX = 'platform:host:';

    private const NOT_FOUND = ['scope' => null];

    public function __construct(private readonly Cache $cache) {}

    public function resolve(string $host): ?ResolvedHost
    {
        $host = self::normalize($host);

        if ($host === $this->adminHost()) {
            return new ResolvedHost(ScopeLevel::Platform);
        }

        /** @var array<string, int|string|null> $data */
        $data = $this->cache->remember(
            self::CACHE_PREFIX.$host,
            (int) config('tenancy.domain_cache_seconds'),
            fn (): array => $this->lookUp($host)?->toArray() ?? self::NOT_FOUND,
        );

        return $data['scope'] === null ? null : ResolvedHost::fromArray($data);
    }

    /** Forget every cached host of an organization, after its status or its domains change. */
    public function forgetOrganization(int $organizationId): void
    {
        Domain::on('platform')->where('organization_id', $organizationId)->pluck('host')
            ->each(fn (string $host) => $this->forget($host));
    }

    public function forget(string $host): void
    {
        $this->cache->forget(self::CACHE_PREFIX.self::normalize($host));
    }

    public function adminHost(): string
    {
        return config('tenancy.admin_subdomain').'.'.config('tenancy.base_domain');
    }

    public static function normalize(string $host): string
    {
        return rtrim(strtolower(trim($host)), '.');
    }

    private function lookUp(string $host): ?ResolvedHost
    {
        $domain = Domain::on('platform')->where('host', $host)->whereNotNull('verified_at')->first();

        if ($domain === null) {
            return null;
        }

        $organization = Organization::on('platform')->find($domain->organization_id);

        if ($organization === null) {
            return null;
        }

        if ($domain->school_id === null) {
            return new ResolvedHost(ScopeLevel::Organization, $organization->id, null, $organization->status);
        }

        $school = School::on('platform')->find($domain->school_id);

        if ($school === null) {
            return null;
        }

        return new ResolvedHost(ScopeLevel::School, $organization->id, $school->id, $organization->status, $school->status);
    }
}
