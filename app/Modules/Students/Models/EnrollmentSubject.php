<?php

namespace App\Modules\Students\Models;

use App\Modules\SchoolSetup\Models\Subject;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's choice in one choice group of the class's subjects for a year (decision 92), such as
 * Hindi for "Second language". The subjects outside a group are taken by all and not stored.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $student_enrollment_id
 * @property string $group_key the group name in lower case
 * @property int $subject_id
 * @property-read StudentEnrollment $enrollment
 * @property-read Subject $subject
 */
class EnrollmentSubject extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    /** @return BelongsTo<StudentEnrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'student_enrollment_id');
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
