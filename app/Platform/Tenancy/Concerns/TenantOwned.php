<?php

namespace App\Platform\Tenancy\Concerns;

use App\Platform\Tenancy\Database\TenantScope;
use App\Platform\Tenancy\Enums\ScopeLevel;
use App\Platform\Tenancy\Exceptions\MissingTenantContext;
use App\Platform\Tenancy\Exceptions\TenantBoundaryViolation;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared behaviour of every tenant-owned model. Use BelongsToSchool or
 * BelongsToOrganization on a model; do not use this trait directly.
 *
 * - Every query is filtered by the current tenant context.
 * - The tenant columns are filled from the context on create, never from input.
 * - The tenant columns can never be changed afterwards.
 *
 * @mixin Model
 */
trait TenantOwned
{
    /** Column holding the organization, or null if the model has none. */
    abstract public function tenantOrganizationColumn(): string;

    /** Column holding the school, or null for an organization-scoped model. */
    abstract public function tenantSchoolColumn(): ?string;

    public static function bootTenantOwned(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(static function (self $model): void {
            $model->assignTenantOnCreate();
        });

        static::updating(static function (self $model): void {
            foreach (array_filter([$model->tenantOrganizationColumn(), $model->tenantSchoolColumn()]) as $column) {
                if ($column !== $model->getKeyName() && $model->isDirty($column)) {
                    throw TenantBoundaryViolation::immutable(static::class, $column);
                }
            }
        });
    }

    /** True when this instance is being used through the cross-tenant platform connection. */
    public function usesPlatformConnection(): bool
    {
        return $this->getConnectionName() === 'platform';
    }

    protected function assignTenantOnCreate(): void
    {
        // The Platform Console sets the tenant columns itself.
        if ($this->usesPlatformConnection()) {
            return;
        }

        $context = app(Tenancy::class)->current() ?? throw MissingTenantContext::forModel(static::class);

        if ($context->scope === ScopeLevel::Platform) {
            throw TenantBoundaryViolation::platformScope(static::class);
        }

        // Whatever the caller passed is overwritten: the context decides, not the input.
        $this->setAttribute($this->tenantOrganizationColumn(), $context->organizationId);

        $schoolColumn = $this->tenantSchoolColumn();

        if ($schoolColumn === null) {
            return;
        }

        if ($context->scope === ScopeLevel::School) {
            $this->setAttribute($schoolColumn, $context->schoolId);
        } elseif ($this->getAttribute($schoolColumn) === null) {
            throw TenantBoundaryViolation::schoolRequired(static::class);
        }
    }
}
