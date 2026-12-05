<?php

namespace App\Platform\Identity\Store;

use App\Platform\Identity\Enums\LoginEventType;
use Illuminate\Database\Eloquent\Model;

/**
 * The security record of sign-ins and account changes. Rows are only ever added.
 *
 * @property int $id
 * @property ?int $user_id
 * @property LoginEventType $event
 */
class LoginEvent extends Model
{
    public $timestamps = false;

    protected $connection = 'platform';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'event' => LoginEventType::class,
            'details' => 'array',
            'occurred_at' => 'datetime',
        ];
    }
}
