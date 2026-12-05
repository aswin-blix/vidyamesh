<?php

namespace App\Platform\Tenancy\Exceptions;

use RuntimeException;

/**
 * Tenant data was touched with no tenant context set. This is always a bug:
 * failing loudly is safer than returning nothing, or everything.
 */
class MissingTenantContext extends RuntimeException
{
    public static function forModel(string $model): self
    {
        return new self("{$model} was used with no tenant context. Tenant data can only be reached inside a resolved request or a tenant job.");
    }

    public static function forJob(string $job): self
    {
        return new self("Job {$job} was dispatched with no tenant context. Dispatch it inside a tenant context, or mark it with the PlatformJob interface.");
    }

    public static function general(): self
    {
        return new self('No tenant context is set.');
    }
}
