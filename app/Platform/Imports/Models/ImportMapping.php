<?php

namespace App\Platform\Imports\Models;

use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

/**
 * The school's last mapping of file headers to an importer's columns, offered next time.
 *
 * @property string $importer_key
 * @property array<string, string> $mapping comparable header text => column key
 * @property int $saved_by
 */
class ImportMapping extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['mapping' => 'array'];
    }
}
