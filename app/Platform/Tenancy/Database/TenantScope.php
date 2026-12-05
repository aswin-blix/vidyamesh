<?php

namespace App\Platform\Tenancy\Database;

use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Platform\Tenancy\Enums\ScopeLevel;
use App\Platform\Tenancy\Exceptions\MissingTenantContext;
use App\Platform\Tenancy\Exceptions\TenantBoundaryViolation;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use LogicException;

/**
 * Layer one of tenant isolation: every query on a tenant-owned model is
 * filtered by the current context. Row-level security repeats the same rule
 * in the database, so a query that escapes this scope still returns nothing.
 *
 * @implements Scope<Model>
 */
class TenantScope implements Scope
{
    /** @param Builder<covariant Model> $builder */
    public function apply(Builder $builder, Model $model): void
    {
        // The platform connection is for the Super Admin console, which works across tenants.
        if ($model->getConnectionName() === 'platform') {
            return;
        }

        $context = app(Tenancy::class)->current() ?? throw MissingTenantContext::forModel($model::class);

        if ($context->scope === ScopeLevel::Platform) {
            throw TenantBoundaryViolation::platformScope($model::class);
        }

        if (! $model instanceof TenantOwnedModel) {
            throw new LogicException($model::class.' uses a tenancy trait and must implement TenantOwnedModel.');
        }

        $organizationColumn = $model->tenantOrganizationColumn();
        $schoolColumn = $model->tenantSchoolColumn();

        $builder->where($model->qualifyColumn($organizationColumn), $context->organizationId);

        if ($schoolColumn !== null && $context->scope === ScopeLevel::School) {
            $builder->where($model->qualifyColumn($schoolColumn), $context->schoolId);
        }
    }
}
