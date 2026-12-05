<?php

namespace App\Platform\Tenancy\Models;

use App\Platform\Tenancy\Concerns\TenantOwned;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Platform\Tenancy\Enums\OrganizationStatus;
use App\Platform\Tenancy\Enums\OrganizationType;
use App\Platform\Tenancy\Exceptions\TenantBoundaryViolation;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The tenant: a trust, society, or company that runs one or more schools.
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string $slug
 * @property OrganizationStatus $status
 * @property OrganizationType $type
 * @property ?string $billing_name
 * @property ?string $billing_gstin
 * @property ?string $billing_address
 * @property ?Carbon $approved_at
 */
class Organization extends Model implements TenantOwnedModel
{
    use HasPublicId;
    use TenantOwned;

    protected $fillable = ['name', 'billing_name', 'billing_gstin', 'billing_address'];

    protected function casts(): array
    {
        return [
            'status' => OrganizationStatus::class,
            'type' => OrganizationType::class,
            'approved_at' => 'datetime',
        ];
    }

    // An organization is its own boundary: the context's organization is this row's key.
    public function tenantOrganizationColumn(): string
    {
        return 'id';
    }

    public function tenantSchoolColumn(): ?string
    {
        return null;
    }

    protected function assignTenantOnCreate(): void
    {
        if (! $this->usesPlatformConnection()) {
            throw TenantBoundaryViolation::consoleOnly(static::class);
        }
    }

    /** @return HasMany<School, $this> */
    public function schools(): HasMany
    {
        return $this->hasMany(School::class);
    }
}
