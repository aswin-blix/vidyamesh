<?php

namespace App\Modules\Fees\Models;

use App\Modules\Fees\Enums\LateFeeMode;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What an installment of some fee heads costs when paid late, in a year (decision 114; document
 * 10, Section 3.4): flat, per day or by slabs, after grace days, up to a cap, charged under a
 * fine head. Archived, never deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $academic_year_id
 * @property string $name
 * @property list<int> $heads
 * @property LateFeeMode $mode
 * @property ?string $amount
 * @property ?list<array{days: int, amount: string}> $slabs
 * @property int $grace_days
 * @property ?string $cap_amount
 * @property int $fee_head_id
 * @property ?CarbonImmutable $archived_at
 * @property-read AcademicYear $academicYear
 * @property-read FeeHead $fineHead
 */
class LateFeeRule extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'archived_at'];

    protected function casts(): array
    {
        return [
            'heads' => 'array', 'slabs' => 'array', 'mode' => LateFeeMode::class, 'amount' => 'decimal:2',
            'cap_amount' => 'decimal:2', 'grace_days' => 'integer', 'archived_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** @return BelongsTo<FeeHead, $this> */
    public function fineHead(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class, 'fee_head_id');
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('archived_at'));
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['name', 'heads', 'mode', 'amount', 'slabs', 'grace_days', 'cap_amount', 'fee_head_id', 'archived_at'];
    }
}
