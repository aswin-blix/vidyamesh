<?php

namespace App\Platform\Plans\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One feature in one plan: on or off for a flag, the number for a limit (null: no limit).
 *
 * @property int $id
 * @property int $plan_id
 * @property int $feature_id
 * @property bool $enabled
 * @property ?int $limit_value
 * @property-read Feature $feature
 */
class PlanFeature extends Model
{
    protected $guarded = ['id'];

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
