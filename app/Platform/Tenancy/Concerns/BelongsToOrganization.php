<?php

namespace App\Platform\Tenancy\Concerns;

use App\Platform\Tenancy\Models\Organization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** For models shared by all schools of one organization (the table kind "Organization"). */
trait BelongsToOrganization
{
    use TenantOwned;

    public function tenantOrganizationColumn(): string
    {
        return 'organization_id';
    }

    public function tenantSchoolColumn(): ?string
    {
        return null;
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
