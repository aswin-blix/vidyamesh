<?php

namespace App\Platform\Access;

use App\Platform\Tenancy\Models\AccessScope;
use App\Platform\Tenancy\Tenancy;

/** The access scope of the current tenant context: this school, this organization, or the platform. */
final class CurrentScope
{
    private ?AccessScope $scope = null;

    public function __construct(private readonly Tenancy $tenancy) {}

    public function get(): ?AccessScope
    {
        $context = $this->tenancy->current();

        if ($context === null) {
            return null;
        }

        if ($this->scope !== null && $this->matches($this->scope)) {
            return $this->scope;
        }

        return $this->scope = AccessScope::query()
            ->where('level', $context->scope->value)
            ->when($context->organizationId === null, fn ($q) => $q->whereNull('organization_id'), fn ($q) => $q->where('organization_id', $context->organizationId))
            ->when($context->schoolId === null, fn ($q) => $q->whereNull('school_id'), fn ($q) => $q->where('school_id', $context->schoolId))
            ->first();
    }

    private function matches(AccessScope $scope): bool
    {
        $context = $this->tenancy->require();

        return $scope->level === $context->scope
            && $scope->organization_id === $context->organizationId
            && $scope->school_id === $context->schoolId;
    }
}
