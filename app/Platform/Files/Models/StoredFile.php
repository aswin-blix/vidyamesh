<?php

namespace App\Platform\Files\Models;

use App\Platform\Files\Enums\ScanStatus;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One file in the private bucket. Named StoredFile because `File` is a facade.
 *
 * @property int $id
 * @property string $ulid
 * @property int $organization_id
 * @property int $school_id
 * @property string $disk
 * @property string $path
 * @property ?string $thumbnail_path
 * @property string $original_name
 * @property ?string $mime
 * @property ?int $size_bytes
 * @property ?string $checksum
 * @property string $category
 * @property ?string $owner_type
 * @property ?int $owner_id
 * @property ScanStatus $scan_status
 * @property int $uploaded_by
 * @property ?CarbonImmutable $uploaded_at
 * @property ?CarbonImmutable $scanned_at
 * @property-read ?Model $owner
 */
class StoredFile extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $table = 'files';

    protected $fillable = ['disk', 'path', 'original_name', 'category', 'uploaded_by'];

    protected $attributes = ['scan_status' => 'pending', 'visibility' => 'private'];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'scan_status' => ScanStatus::class,
            'uploaded_at' => 'immutable_datetime',
            'scanned_at' => 'immutable_datetime',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function auditSubjectType(): string
    {
        return 'file';
    }

    public function isUploaded(): bool
    {
        return $this->uploaded_at !== null;
    }

    public function isScannedClean(): bool
    {
        return $this->scan_status === ScanStatus::Clean;
    }
}
