<?php

namespace App\Platform\Identity\Models;

use App\Platform\Identity\Enums\UserStatus;
use App\Platform\Identity\Store\AccessToken;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\TransientToken;

/**
 * One row per person, whatever schools they belong to. What a person may do
 * comes from memberships and roles, never from this row.
 *
 * Signed-in users are loaded by the identity store through the platform
 * connection. Read through the tenant connection, a user row shows only its
 * public columns, and only for members of the current organization.
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property ?string $mobile
 * @property ?string $email
 * @property ?string $password
 * @property ?Carbon $password_changed_at
 * @property ?Carbon $mobile_verified_at
 * @property ?Carbon $email_verified_at
 * @property ?string $two_factor_secret
 * @property ?array<int, string> $two_factor_recovery_codes
 * @property ?Carbon $two_factor_confirmed_at
 * @property string $locale
 * @property UserStatus $status
 * @property ?Carbon $last_login_at
 * @property bool $reverify_required
 */
class User extends Authenticatable
{
    /** @use HasApiTokens<AccessToken|TransientToken> */
    use HasApiTokens;

    use HasPublicId;

    protected $fillable = ['name', 'locale'];

    protected $hidden = ['password', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected $attributes = [
        'locale' => 'en',
        'status' => 'active',
    ];

    /** The columns the application role may read; the rest are secrets. */
    public const PUBLIC_COLUMNS = ['id', 'ulid', 'name', 'mobile', 'email', 'locale', 'status', 'last_login_at', 'created_at', 'updated_at'];

    /**
     * Read through the tenant connection, a user row has only its public columns:
     * the application role is not allowed to read the others.
     */
    protected static function booted(): void
    {
        static::addGlobalScope('public_columns', function (Builder $query): void {
            if ($query->getModel()->getConnectionName() !== 'platform' && $query->getQuery()->columns === null) {
                $query->select(array_map(fn (string $c) => $query->getModel()->qualifyColumn($c), self::PUBLIC_COLUMNS));
            }
        });
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'password_changed_at' => 'datetime',
            'mobile_verified_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'status' => UserStatus::class,
            'last_login_at' => 'datetime',
            'reverify_required' => 'boolean',
        ];
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    /** Only meaningful on a row read through the platform connection, which sees the column. */
    public function hasPassword(): bool
    {
        return $this->getRawOriginal('password') !== null;
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }
}
