<?php

namespace App\Platform\Imports\Models;

use App\Platform\Imports\Enums\RowStatus;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

/**
 * One row of an import batch: as read, as normalised, what was wrong with it, and the record it made.
 *
 * @property int $id
 * @property int $import_batch_id
 * @property int $row_no
 * @property array<int|string, mixed> $raw by header index
 * @property ?array<string, mixed> $values by column key
 * @property ?array<string, string> $errors column key, or "row", => message
 * @property ?list<string> $warnings
 * @property RowStatus $status
 * @property ?string $created_type
 * @property ?int $created_id
 */
class ImportRow extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return [
            'raw' => 'array',
            'values' => 'array',
            'errors' => 'array',
            'warnings' => 'array',
            'status' => RowStatus::class,
        ];
    }
}
