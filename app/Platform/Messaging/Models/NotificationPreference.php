<?php

namespace App\Platform\Messaging\Models;

use App\Platform\Tenancy\Concerns\BelongsToOrganization;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

/**
 * A person's choice for one category and channel, or (category and channel empty) their quiet hours.
 * Kept per organization, so it follows them across its schools.
 *
 * @property int $id
 * @property int $user_id
 * @property ?string $category
 * @property ?string $channel
 * @property bool $enabled
 * @property ?string $quiet_from
 * @property ?string $quiet_to
 */
class NotificationPreference extends Model implements TenantOwnedModel
{
    use BelongsToOrganization;
    use HasPublicId;

    protected $fillable = ['user_id', 'category', 'channel', 'enabled', 'quiet_from', 'quiet_to'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
