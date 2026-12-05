<?php

namespace App\Platform\Console\Implementation\Models;

use App\Platform\Console\Implementation\Enums\ItemStatus;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One checklist item of a school's implementation tracker (decision 75). The school may read
 * it; only the Super Admin console writes it.
 *
 * @property int $id
 * @property string $ulid
 * @property int $organization_id
 * @property int $school_id
 * @property string $key
 * @property ItemStatus $status
 * @property ?int $owner_user_id Vidyamesh staff member responsible
 * @property ?CarbonImmutable $due_on
 * @property ?CarbonImmutable $done_on
 * @property ?string $notes
 * @property CarbonImmutable $updated_at
 */
class ImplementationItem extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return [
            'status' => ItemStatus::class,
            'due_on' => 'immutable_date',
            'done_on' => 'immutable_date',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
