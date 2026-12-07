<?php

namespace App\Modules\Staff\Models;

use App\Modules\Staff\Enums\QualificationKind;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A qualification of a member of staff (decision 101): a degree, a teaching eligibility or a training with its hours, with a copy of the certificate if there is one.
 * Verified with the original by someone; removed with a reason, never deleted (the file stays).
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $staff_id
 * @property QualificationKind $kind
 * @property string $title
 * @property ?string $institution
 * @property ?int $year
 * @property ?string $hours
 * @property ?int $file_id
 * @property-read ?StoredFile $file
 * @property ?CarbonImmutable $verified_at
 * @property ?int $verified_by
 * @property ?CarbonImmutable $removed_at
 * @property ?int $removed_by
 * @property ?string $removed_reason
 * @property CarbonImmutable $created_at
 * @property-read Staff $staff
 */
class StaffQualification extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    protected $table = 'staff_qualifications';

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'verified_at', 'verified_by', 'removed_at', 'removed_by', 'removed_reason'];

    protected function casts(): array
    {
        return ['kind' => QualificationKind::class, 'year' => 'integer', 'hours' => 'decimal:1', 'verified_at' => 'immutable_datetime', 'removed_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Staff, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    public function auditLabel(): string
    {
        $this->loadMissing('staff');

        return "{$this->staff->full_name} ({$this->staff->employee_code})";
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['kind', 'title', 'institution', 'year', 'hours', 'file_id', 'verified_at', 'verified_by', 'removed_at', 'removed_by', 'removed_reason'];
    }
}
