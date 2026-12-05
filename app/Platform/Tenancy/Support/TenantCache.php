<?php

namespace App\Platform\Tenancy\Support;

use App\Platform\Tenancy\Enums\ScopeLevel;
use App\Platform\Tenancy\Tenancy;
use Closure;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * The cache for tenant data. Every key is prefixed with the current
 * organization and school, so one school can never read another's entry.
 * Modules use this class; using the cache facade directly is blocked by the
 * architecture test.
 */
final class TenantCache
{
    public function __construct(
        private readonly Cache $cache,
        private readonly Tenancy $tenancy,
    ) {}

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->cache->get($this->key($key), $default);
    }

    public function put(string $key, mixed $value, int $seconds): void
    {
        $this->cache->put($this->key($key), $value, $seconds);
    }

    /** Store only if the key is not there yet. Atomic, so two workers cannot both claim it. */
    public function add(string $key, mixed $value, int $seconds): bool
    {
        return $this->cache->add($this->key($key), $value, $seconds);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function remember(string $key, int $seconds, Closure $callback): mixed
    {
        return $this->cache->remember($this->key($key), $seconds, $callback);
    }

    public function forget(string $key): void
    {
        $this->cache->forget($this->key($key));
    }

    public function key(string $key): string
    {
        $context = $this->tenancy->require();

        return match ($context->scope) {
            ScopeLevel::Platform => "platform:{$key}",
            ScopeLevel::Organization => "org:{$context->organizationId}:{$key}",
            ScopeLevel::School => "org:{$context->organizationId}:school:{$context->schoolId}:{$key}",
        };
    }
}
