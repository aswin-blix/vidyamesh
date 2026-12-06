<?php

namespace App\Platform\Imports\Models;

use App\Platform\Files\Models\StoredFile;
use App\Platform\Imports\Enums\BatchStatus;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One uploaded file going through an importer (decision 84). Never deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property string $importer_key
 * @property int $file_id
 * @property BatchStatus $status
 * @property ?list<string> $headers
 * @property ?array<int|string, string> $mapping header index => column key
 * @property int $total_rows
 * @property int $ok_rows
 * @property int $warning_rows
 * @property int $error_rows
 * @property int $imported_rows
 * @property int $failed_rows
 * @property ?array<string, string> $totals
 * @property ?string $failure
 * @property int $started_by
 * @property ?CarbonImmutable $checked_at
 * @property ?CarbonImmutable $completed_at
 * @property ?CarbonImmutable $rolled_back_at
 * @property ?int $rolled_back_by
 * @property CarbonImmutable $created_at
 * @property-read StoredFile $file
 */
class ImportBatch extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return [
            'status' => BatchStatus::class,
            'headers' => 'array',
            'mapping' => 'array',
            'totals' => 'array',
            'checked_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'rolled_back_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    /** @return HasMany<ImportRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class)->orderBy('row_no');
    }
}
