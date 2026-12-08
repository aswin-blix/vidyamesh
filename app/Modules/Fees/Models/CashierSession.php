<?php

namespace App\Modules\Fees\Models;

use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A person's time at the fee counter (decision 120; document 10, Section 10): opened with the
 * cash in the drawer; every payment taken at the counter belongs to it. One open session a person
 * in a school. Closing it, with the cash counted, comes with day-end closing (part D).
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $cashier_user_id
 * @property CarbonImmutable $opened_at
 * @property string $opening_cash
 * @property string $status
 * @property ?CarbonImmutable $closed_at
 * @property-read Collection<int, Payment> $payments
 */
class CashierSession extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    public const OPEN = 'open';

    public const CLOSED = 'closed';

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['opening_cash' => 'decimal:2', 'opened_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime'];
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }
}
