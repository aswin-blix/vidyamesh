<?php

namespace App\Modules\Guardians\Models;

use App\Modules\Guardians\Enums\GuardianLanguage;
use App\Modules\Guardians\Enums\IncomeBand;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToOrganization;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A parent or guardian (decision 94). Belongs to the organization, so one parent with children at
 * two campuses is one record; each campus sees its own links. Never deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $organization_id
 * @property string $full_name
 * @property ?string $name_local
 * @property ?string $mobile +91 and ten digits
 * @property ?string $alt_mobile
 * @property ?string $email
 * @property ?string $occupation
 * @property ?string $education
 * @property ?IncomeBand $income_band
 * @property GuardianLanguage $language
 * @property ?array{line?: ?string, city?: ?string, state?: ?string, pin_code?: ?string} $address
 * @property-read Collection<int, GuardianLink> $links this school's links, ended ones too
 */
class Guardian extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToOrganization;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id'];

    protected function casts(): array
    {
        return ['income_band' => IncomeBand::class, 'language' => GuardianLanguage::class, 'address' => 'array'];
    }

    /** @return HasMany<GuardianLink, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(GuardianLink::class);
    }

    public function auditLabel(): string
    {
        return $this->full_name;
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['full_name', 'name_local', 'mobile', 'alt_mobile', 'email', 'occupation', 'education', 'income_band', 'language', 'address'];
    }
}
