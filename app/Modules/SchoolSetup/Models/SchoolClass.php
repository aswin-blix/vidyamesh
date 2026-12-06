<?php

namespace App\Modules\SchoolSetup\Models;

use App\Modules\SchoolSetup\Enums\ClassStage;
use App\Modules\SchoolSetup\Models\Concerns\Archivable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A class the school offers, such as LKG or Class 6 (decision 85). Never named Class in code.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property string $name
 * @property string $code
 * @property ClassStage $stage
 * @property int $level
 * @property ?int $next_class_id
 * @property-read ?SchoolClass $nextClass
 * @property ?CarbonImmutable $archived_at
 */
class SchoolClass extends Model implements TenantOwnedModel
{
    use Archivable;
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'archived_at'];

    protected function casts(): array
    {
        return ['stage' => ClassStage::class, 'level' => 'integer', 'archived_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function nextClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'next_class_id');
    }
}
