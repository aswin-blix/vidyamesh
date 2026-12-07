<?php

namespace App\Modules\Staff\Models;

use App\Modules\Staff\Enums\StaffDocumentKind;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A document of a member of staff (decision 101), with its file and, where it runs out, its expiry date.
 * Verified with the original by someone; removed with a reason, never deleted (the file stays).
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $staff_id
 * @property StaffDocumentKind $kind
 * @property ?string $title
 * @property ?string $number
 * @property ?CarbonImmutable $expires_on
 * @property int $file_id
 * @property-read StoredFile $file
 * @property ?CarbonImmutable $verified_at
 * @property ?int $verified_by
 * @property ?CarbonImmutable $removed_at
 * @property ?int $removed_by
 * @property ?string $removed_reason
 * @property-read Staff $staff
 */
class StaffDocument extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    protected $table = 'staff_documents';

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'verified_at', 'verified_by', 'removed_at', 'removed_by', 'removed_reason'];

    protected function casts(): array
    {
        return ['kind' => StaffDocumentKind::class, 'expires_on' => 'immutable_date', 'verified_at' => 'immutable_datetime', 'removed_at' => 'immutable_datetime'];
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
        return ['kind', 'title', 'number', 'file_id', 'expires_on', 'verified_at', 'verified_by', 'removed_at', 'removed_by', 'removed_reason'];
    }
}
