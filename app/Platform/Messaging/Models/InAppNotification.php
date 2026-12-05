<?php

namespace App\Platform\Messaging\Models;

use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One entry in a person's in-app inbox in a school (the bell). Partitioned by month.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $user_id
 * @property string $type
 * @property string $title
 * @property ?string $body
 * @property array<string, mixed> $data
 * @property ?int $message_id
 * @property ?CarbonImmutable $read_at
 * @property CarbonImmutable $created_at
 */
class InAppNotification extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $table = 'notifications';

    protected $fillable = ['user_id', 'type', 'title', 'body', 'data', 'message_id'];

    protected $attributes = ['data' => '{}'];

    protected function casts(): array
    {
        return ['data' => 'array', 'read_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
