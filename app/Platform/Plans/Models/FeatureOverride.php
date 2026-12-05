<?php

namespace App\Platform\Plans\Models;

use App\Platform\Tenancy\Concerns\BelongsToOrganization;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A feature set differently from the plan, for the whole organization (school empty) or one
 * school, with the reason. Only the Super Admin console writes these (decision 73).
 *
 * @property int $id
 * @property string $ulid
 * @property int $organization_id
 * @property ?int $school_id
 * @property int $feature_id
 * @property bool $enabled
 * @property ?int $limit_value
 * @property string $reason
 * @property ?int $created_by
 * @property-read Feature $feature
 */
class FeatureOverride extends Model implements TenantOwnedModel
{
    use BelongsToOrganization;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'limit_value' => 'integer'];
    }

    /** @return BelongsTo<Feature, $this> */
    public function feature(): BelongsTo
    {
        return $this->belongsTo(Feature::class);
    }
}
