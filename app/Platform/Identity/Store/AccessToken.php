<?php

namespace App\Platform\Identity\Store;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * A mobile app's API token. It identifies the person, not a school.
 * Lives in a table the application role cannot read.
 *
 * @property ?int $user_device_id
 * @property ?Carbon $expires_at
 */
class AccessToken extends PersonalAccessToken
{
    protected $connection = 'platform';

    protected $table = 'personal_access_tokens';

    /** @return BelongsTo<UserDevice, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(UserDevice::class, 'user_device_id');
    }
}
