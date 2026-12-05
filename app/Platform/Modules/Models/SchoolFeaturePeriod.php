<?php

namespace App\Platform\Modules\Models;

use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One stretch of time a school had a module, or a part of one, switched on (decision 80).
 * The feature is on while a row has no end. Rows are never deleted: together they are the
 * record of what the school used and when.
 *
 * @property int $id
 * @property string $ulid
 * @property int $organization_id
 * @property int $school_id
 * @property string $feature
 * @property CarbonImmutable $started_at
 * @property ?int $started_by
 * @property ?CarbonImmutable $ended_at
 * @property ?int $ended_by
 * @property ?string $end_reason
 */
class SchoolFeaturePeriod extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['started_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }
}
