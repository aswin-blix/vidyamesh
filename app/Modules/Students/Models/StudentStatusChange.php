<?php

namespace App\Modules\Students\Models;

use App\Modules\Students\Enums\StudentStatus;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One step of a student's leaving and coming back (decision 106): withdrawn, struck off,
 * re-admitted, transferred with a TC. Only ever added to; never changed or deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $student_id
 * @property StudentStatus $from_status
 * @property StudentStatus $to_status
 * @property CarbonImmutable $effective_on
 * @property string $reason
 * @property int $changed_by
 * @property ?int $approval_request_id
 * @property CarbonImmutable $created_at
 */
class StudentStatusChange extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['from_status' => StudentStatus::class, 'to_status' => StudentStatus::class, 'effective_on' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }
}
