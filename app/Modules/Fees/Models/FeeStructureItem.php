<?php

namespace App\Modules\Fees\Models;

use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One installment of a fee head in a structure (decision 112): the period it covers (its first
 * day is when it accrues), when it is due, and the amount. Changed only while the structure is a draft.
 *
 * @property int $id
 * @property string $ulid
 * @property int $fee_structure_id
 * @property int $fee_head_id
 * @property string $label
 * @property CarbonImmutable $period_start
 * @property CarbonImmutable $period_end
 * @property CarbonImmutable $due_on
 * @property string $amount
 * @property-read FeeStructure $structure
 * @property-read FeeHead $head
 */
class FeeStructureItem extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['period_start' => 'immutable_date', 'period_end' => 'immutable_date', 'due_on' => 'immutable_date', 'amount' => 'decimal:2'];
    }

    /** @return BelongsTo<FeeStructure, $this> */
    public function structure(): BelongsTo
    {
        return $this->belongsTo(FeeStructure::class, 'fee_structure_id');
    }

    /** @return BelongsTo<FeeHead, $this> */
    public function head(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class, 'fee_head_id');
    }
}
