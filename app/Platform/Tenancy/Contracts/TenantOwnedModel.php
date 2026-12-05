<?php

namespace App\Platform\Tenancy\Contracts;

/**
 * Implemented by every tenant-owned model. The BelongsToSchool and
 * BelongsToOrganization traits provide the methods.
 */
interface TenantOwnedModel
{
    public function tenantOrganizationColumn(): string;

    public function tenantSchoolColumn(): ?string;
}
