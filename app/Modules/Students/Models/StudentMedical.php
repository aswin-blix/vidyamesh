<?php

namespace App\Modules\Students\Models;

use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's medical details (decision 95), each encrypted in the database. Seen only with
 * `students.medical.view`, and every showing is logged; changes are logged with the values hidden.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $student_id
 * @property ?string $allergies
 * @property ?string $conditions
 * @property ?string $medications
 * @property ?string $vaccinations
 * @property ?string $doctor
 * @property ?string $emergency_contact
 * @property-read Student $student
 */
class StudentMedical extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    public const FIELDS = ['allergies', 'conditions', 'medications', 'vaccinations', 'doctor', 'emergency_contact'];

    protected $table = 'student_medical';

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected $hidden = self::FIELDS;

    protected function casts(): array
    {
        return array_fill_keys(self::FIELDS, 'encrypted');
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function auditLabel(): string
    {
        $this->loadMissing('student');

        return "{$this->student->full_name} ({$this->student->admission_no})";
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return self::FIELDS;
    }

    /** @return list<string> */
    protected function auditedSensitiveFields(): array
    {
        return self::FIELDS;
    }
}
