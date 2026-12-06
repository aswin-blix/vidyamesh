<?php

namespace App\Modules\Students\Models;

use App\Modules\Students\Enums\DocumentKind;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A copy of one of the student's certificates (decision 95). Verified by someone who saw the
 * original; removed with a reason, never deleted, and the file stays.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $student_id
 * @property DocumentKind $kind
 * @property ?string $title
 * @property ?string $number
 * @property int $file_id
 * @property ?CarbonImmutable $verified_at
 * @property ?int $verified_by
 * @property ?CarbonImmutable $removed_at
 * @property ?int $removed_by
 * @property ?string $removed_reason
 * @property-read Student $student
 * @property-read StoredFile $file
 */
class StudentDocument extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'verified_at', 'verified_by', 'removed_at', 'removed_by', 'removed_reason'];

    protected function casts(): array
    {
        return ['kind' => DocumentKind::class, 'verified_at' => 'immutable_datetime', 'removed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    public function auditLabel(): string
    {
        $this->loadMissing('student');

        return "{$this->student->full_name} ({$this->student->admission_no}): ".($this->title ?? $this->kind->value);
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['kind', 'title', 'number', 'file_id', 'verified_at', 'removed_at', 'removed_reason'];
    }
}
