<?php

namespace App\Modules\Fees\Models;

use App\Modules\Fees\Enums\AllocationOrder;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

/**
 * A school's fee settings (decision 118), one row a school, made when first saved: until then the
 * defaults hold. For now, the order in which payments settle dues.
 *
 * @property int $id
 * @property string $ulid
 * @property AllocationOrder $allocation_order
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
        return ['allocation_order' => AllocationOrder::class];
    }

    /** This school's settings, or the defaults when none were saved. */
    public static function current(): self
    {
        return self::query()->first() ?? new self(['allocation_order' => AllocationOrder::DueDate]);
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['allocation_order'];
    }
}
