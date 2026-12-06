<?php

namespace App\Modules\Students\Models;

use App\Modules\SchoolSetup\Models\Batch;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student in a batch of the same year (decision 92). Leaving the batch removes the row; the
 * enrollment's history keeps that the student was in it.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $batch_id
 * @property int $student_enrollment_id
 * @property-read Batch $batch
 * @property-read StudentEnrollment $enrollment
 */
class BatchStudent extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    /** @return BelongsTo<Batch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /** @return BelongsTo<StudentEnrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'student_enrollment_id');
    }
}
