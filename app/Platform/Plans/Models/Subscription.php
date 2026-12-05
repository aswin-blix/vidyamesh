<?php

namespace App\Platform\Plans\Models;

use App\Platform\Plans\Enums\BillingUnit;
use App\Platform\Plans\Enums\SubscriptionStatus;
use App\Platform\Tenancy\Concerns\BelongsToOrganization;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An organization's subscription to a plan. Schools read it; only the Super Admin
 * console writes it (the application role cannot, decision 73).
 *
 * @property int $id
 * @property string $ulid
 * @property int $organization_id
 * @property int $plan_id
 * @property SubscriptionStatus $status
 * @property BillingUnit $billing_unit
 * @property string $price decimal string, rupees, agreed when it started or last changed
 * @property CarbonImmutable $starts_on
 * @property ?CarbonImmutable $ends_on paid until, inclusive; null during a trial
 * @property ?CarbonImmutable $trial_ends_on
 * @property ?CarbonImmutable $grace_ends_on
 * @property ?CarbonImmutable $ended_on
 * @property-read Plan $plan
 */
class Subscription extends Model implements TenantOwnedModel
{
    use BelongsToOrganization;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id'];

    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'billing_unit' => BillingUnit::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'trial_ends_on' => 'immutable_date',
            'grace_ends_on' => 'immutable_date',
            'ended_on' => 'immutable_date',
        ];
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
