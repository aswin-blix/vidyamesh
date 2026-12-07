<?php

namespace App\Modules\Fees\Models;

use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A group of fee heads, such as Tuition or Transport, shown together on structures, receipts and
 * reports (decision 111). Archived, never deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property string $name
 * @property int $sort_order
 * @property ?CarbonImmutable $archived_at
 */
class FeeGroup extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['archived_at' => 'immutable_datetime'];
    }

    /** @return HasMany<FeeHead, $this> */
    public function heads(): HasMany
    {
        return $this->hasMany(FeeHead::class);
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
        return ['name', 'sort_order', 'archived_at'];
    }

    public function auditLabel(): ?string
    {
        return $this->name;
    }
}
