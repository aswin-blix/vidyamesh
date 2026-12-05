<?php

namespace App\Platform\Identity\Store;

use App\Platform\Identity\Enums\DevicePlatform;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A browser session or a phone a person is signed in on. Revoking the row
 * signs that device out.
 *
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property string $name
 * @property DevicePlatform $platform
 * @property ?string $host
 * @property ?string $push_token
 * @property ?string $push_token_hash
 * @property ?string $app_version
 * @property ?Carbon $last_seen_at
 * @property ?string $last_ip
 * @property ?Carbon $revoked_at
 * @property Carbon $created_at
 */
class UserDevice extends Model
{
    use HasPublicId;

    protected $connection = 'platform';

    protected $guarded = ['id', 'ulid'];

    protected $hidden = ['push_token', 'push_token_hash'];

    protected function casts(): array
    {
        return [
            'platform' => DevicePlatform::class,
            'push_token' => 'encrypted',
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
