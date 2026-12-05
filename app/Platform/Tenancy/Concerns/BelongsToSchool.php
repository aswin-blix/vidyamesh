<?php

namespace App\Platform\Tenancy\Concerns;

use App\Platform\Tenancy\Models\School;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** For models whose rows belong to one school (the table kind "School"). */
trait BelongsToSchool
{
    use TenantOwned;

    public function tenantOrganizationColumn(): string
    {
        return 'organization_id';
    }

    public function tenantSchoolColumn(): ?string
    {
        return 'school_id';
    }

    /** @return BelongsTo<School, $this> */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
