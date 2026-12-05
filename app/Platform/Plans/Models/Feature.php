<?php

namespace App\Platform\Plans\Models;

use App\Platform\Plans\Enums\FeatureKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A feature a plan can switch on or limit: a copy of the code's catalogue (PlanFeatureRegistry).
 *
 * @property int $id
 * @property string $key
 * @property string $module
 * @property FeatureKind $kind
 * @property ?CarbonImmutable $removed_at
 */
class Feature extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['kind' => FeatureKind::class, 'removed_at' => 'immutable_datetime'];
    }
}
