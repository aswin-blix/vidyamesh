<?php

namespace App\Platform\Tenancy;

use App\Platform\Tenancy\Enums\OrganizationStatus;
use App\Platform\Tenancy\Enums\SchoolStatus;
use App\Platform\Tenancy\Enums\ScopeLevel;

/** What a request host leads to. Small and serializable, so it can be cached. */
final readonly class ResolvedHost
{
    public function __construct(
        public ScopeLevel $scope,
        public ?int $organizationId = null,
        public ?int $schoolId = null,
        public ?OrganizationStatus $organizationStatus = null,
        public ?SchoolStatus $schoolStatus = null,
    ) {}

    public function isReachable(): bool
    {
        if ($this->scope === ScopeLevel::Platform) {
            return true;
        }

        return ($this->organizationStatus?->isReachable() ?? false)
            && ($this->schoolStatus === null || $this->schoolStatus->isReachable());
    }

    public function isReadOnly(): bool
    {
        return $this->organizationStatus?->isReadOnly() ?? false;
    }

    public function toContext(): TenantContext
    {
        return match ($this->scope) {
            ScopeLevel::Platform => TenantContext::platform(),
            ScopeLevel::Organization => TenantContext::organization((int) $this->organizationId),
            ScopeLevel::School => TenantContext::school((int) $this->organizationId, (int) $this->schoolId),
        };
    }

    /** @return array<string, int|string|null> */
    public function toArray(): array
    {
        return [
            'scope' => $this->scope->value,
            'organization_id' => $this->organizationId,
            'school_id' => $this->schoolId,
            'organization_status' => $this->organizationStatus?->value,
            'school_status' => $this->schoolStatus?->value,
        ];
    }

    /** @param array<string, int|string|null> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            ScopeLevel::from((string) $data['scope']),
            isset($data['organization_id']) ? (int) $data['organization_id'] : null,
            isset($data['school_id']) ? (int) $data['school_id'] : null,
            isset($data['organization_status']) ? OrganizationStatus::from((string) $data['organization_status']) : null,
            isset($data['school_status']) ? SchoolStatus::from((string) $data['school_status']) : null,
        );
    }
}
