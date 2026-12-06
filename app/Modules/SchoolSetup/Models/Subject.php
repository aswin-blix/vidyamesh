<?php

namespace App\Modules\SchoolSetup\Models;

use App\Modules\SchoolSetup\Enums\SubjectKind;
use App\Modules\SchoolSetup\Models\Concerns\Archivable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A subject the school teaches, such as Mathematics or Tamil (decision 85).
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property string $name
 * @property ?string $name_local
 * @property ?string $code
 * @property ?string $board_code
 * @property SubjectKind $kind
 * @property ?CarbonImmutable $archived_at
 */
class Subject extends Model implements TenantOwnedModel
{
    use Archivable;
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'archived_at'];

    protected function casts(): array
    {
        return ['kind' => SubjectKind::class, 'archived_at' => 'immutable_datetime'];
    }
}
