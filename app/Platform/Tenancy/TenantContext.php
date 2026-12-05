<?php

namespace App\Platform\Tenancy;

use App\Platform\Tenancy\Enums\ScopeLevel;
use InvalidArgumentException;

/**
 * Who is asking, and inside which boundary, for one request or one job.
 * Built only on the server, from the request host and the user's memberships.
 */
final readonly class TenantContext
{
    private function __construct(
        public ScopeLevel $scope,
        public ?int $organizationId = null,
        public ?int $schoolId = null,
        public ?int $academicYearId = null,
        public ?int $userId = null,
        public ?int $impersonatorId = null,
    ) {}

    public static function platform(?int $userId = null): self
    {
        return new self(ScopeLevel::Platform, userId: $userId);
    }

    public static function organization(int $organizationId, ?int $userId = null): self
    {
        return new self(ScopeLevel::Organization, $organizationId, userId: $userId);
    }

    public static function school(int $organizationId, int $schoolId, ?int $academicYearId = null, ?int $userId = null): self
    {
        return new self(ScopeLevel::School, $organizationId, $schoolId, $academicYearId, $userId);
    }

    public function withUser(int $userId, ?int $impersonatorId = null): self
    {
        return new self($this->scope, $this->organizationId, $this->schoolId, $this->academicYearId, $userId, $impersonatorId);
    }

    public function withAcademicYear(int $academicYearId): self
    {
        return new self($this->scope, $this->organizationId, $this->schoolId, $academicYearId, $this->userId, $this->impersonatorId);
    }

    public function isPlatform(): bool
    {
        return $this->scope === ScopeLevel::Platform;
    }

    public function isSchool(): bool
    {
        return $this->scope === ScopeLevel::School;
    }

    /** Vidyamesh support is signed in as the user (decision 76). */
    public function isImpersonated(): bool
    {
        return $this->impersonatorId !== null;
    }

    /** @return array{scope: string, organization_id: ?int, school_id: ?int, academic_year_id: ?int, user_id: ?int, impersonator_id: ?int} */
    public function toArray(): array
    {
        return [
            'scope' => $this->scope->value,
            'organization_id' => $this->organizationId,
            'school_id' => $this->schoolId,
            'academic_year_id' => $this->academicYearId,
            'user_id' => $this->userId,
            'impersonator_id' => $this->impersonatorId,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $scope = ScopeLevel::from((string) ($data['scope'] ?? ''));
        $int = fn (string $key): ?int => isset($data[$key]) ? (int) $data[$key] : null;

        $context = new self(
            $scope,
            $int('organization_id'),
            $int('school_id'),
            $int('academic_year_id'),
            $int('user_id'),
            $int('impersonator_id'),
        );

        $valid = match ($scope) {
            ScopeLevel::Platform => $context->organizationId === null && $context->schoolId === null,
            ScopeLevel::Organization => $context->organizationId !== null && $context->schoolId === null,
            ScopeLevel::School => $context->organizationId !== null && $context->schoolId !== null,
        };

        if (! $valid) {
            throw new InvalidArgumentException('The tenant context does not match its scope.');
        }

        return $context;
    }
}
