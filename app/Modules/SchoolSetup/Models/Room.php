<?php

namespace App\Modules\SchoolSetup\Models;

use App\Modules\SchoolSetup\Enums\RoomKind;
use App\Modules\SchoolSetup\Models\Concerns\Archivable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A room: a classroom, lab or hall (decision 85).
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property string $name
 * @property RoomKind $kind
 * @property ?int $capacity
 * @property ?CarbonImmutable $archived_at
 */
class Room extends Model implements TenantOwnedModel
{
    use Archivable;
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'archived_at'];

    protected function casts(): array
    {
        return ['kind' => RoomKind::class, 'capacity' => 'integer', 'archived_at' => 'immutable_datetime'];
    }
}
