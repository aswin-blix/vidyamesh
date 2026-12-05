<?php

namespace App\Platform\Plans\Models;

use App\Platform\Plans\Enums\BillingUnit;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What the platform sells: a price and the features and limits that come with it.
 * Data the Super Admin console edits, never constants in code (decision 73).
 *
 * @property int $id
 * @property string $ulid
 * @property string $code
 * @property string $name
 * @property ?string $description
 * @property BillingUnit $billing_unit
 * @property string $price decimal string, rupees
 * @property int $trial_days
 * @property bool $is_sample
 * @property bool $is_active
 */
class Plan extends Model
{
    use HasPublicId;

    protected $guarded = ['id', 'ulid'];

    protected function casts(): array
    {
        return ['billing_unit' => BillingUnit::class, 'trial_days' => 'integer', 'is_sample' => 'boolean', 'is_active' => 'boolean'];
    }

    /** @return HasMany<PlanFeature, $this> */
    public function features(): HasMany
    {
        return $this->hasMany(PlanFeature::class);
    }
}
