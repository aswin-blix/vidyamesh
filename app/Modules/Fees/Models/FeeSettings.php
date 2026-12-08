<?php

namespace App\Modules\Fees\Models;

use App\Modules\Fees\Enums\AllocationOrder;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A school's fee settings (decision 118), one row a school, made when first saved: until then the
 * defaults hold: the order in which payments settle dues, and what a bounced cheque costs the
 * family (decision 122: a fine or charge head and an amount, none until set).
 *
 * @property int $id
 * @property string $ulid
 * @property AllocationOrder $allocation_order
 * @property ?int $bounce_fee_head_id
 * @property ?string $bounce_charge
 * @property-read ?FeeHead $bounceHead
 * @property ?int $updated_by
 */
class FeeSettings extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    protected $table = 'fee_settings';

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['allocation_order' => AllocationOrder::class, 'bounce_charge' => 'decimal:2'];
    }

    /** @return BelongsTo<FeeHead, $this> */
    public function bounceHead(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class, 'bounce_fee_head_id');
    }

    /** This school's settings, or the defaults when none were saved. */
    public static function current(): self
    {
        return self::query()->first() ?? new self(['allocation_order' => AllocationOrder::DueDate]);
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['allocation_order', 'bounce_fee_head_id', 'bounce_charge'];
    }
}
