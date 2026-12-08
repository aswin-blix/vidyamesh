<?php

namespace App\Modules\Fees\Models;

use App\Modules\Fees\Enums\ConcessionKind;
use App\Modules\Fees\Enums\ConcessionMode;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A kind of concession the school gives (decision 114), with the usual amount to start from.
 * Archived, never deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property ConcessionKind $kind
 * @property ?ConcessionMode $default_mode
 * @property ?string $default_value
 * @property ?CarbonImmutable $archived_at
 */
class ConcessionType extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'archived_at'];

    protected function casts(): array
    {
        return ['kind' => ConcessionKind::class, 'default_mode' => ConcessionMode::class, 'default_value' => 'decimal:2', 'archived_at' => 'immutable_datetime'];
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
        return ['name', 'kind', 'default_mode', 'default_value', 'archived_at'];
    }
}
