<?php

namespace App\Modules\Guardians\Models;

use App\Modules\Students\Models\Student;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone other than a guardian whom the school lets collect a student (decision 95), until an
 * optional last date. Removed with a reason, never deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $student_id
 * @property string $name
 * @property string $relation
 * @property ?string $mobile
 * @property ?int $photo_file_id
 * @property ?CarbonImmutable $valid_until
 * @property ?CarbonImmutable $removed_at
 * @property ?int $removed_by
 * @property ?string $removed_reason
 * @property-read Student $student
 * @property-read ?StoredFile $photo
 */
class PickupPerson extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    protected $table = 'pickup_persons';

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'removed_at', 'removed_by', 'removed_reason'];

    protected function casts(): array
    {
        return ['valid_until' => 'immutable_date', 'removed_at' => 'immutable_datetime'];
    }

    /** May collect the student today: not removed, and not past the last date (in India). */
    public function isCurrent(): bool
    {
        return $this->removed_at === null
            && ($this->valid_until === null || $this->valid_until->toDateString() >= CarbonImmutable::now('Asia/Kolkata')->toDateString());
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'photo_file_id');
    }

    public function auditLabel(): string
    {
        $this->loadMissing('student');

        return "{$this->name} – {$this->student->full_name} ({$this->student->admission_no})";
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['name', 'relation', 'mobile', 'photo_file_id', 'valid_until', 'removed_at', 'removed_reason'];
    }
}
