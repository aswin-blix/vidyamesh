<?php

namespace App\Platform\Access\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One entry of the permission catalogue. A platform table, synced from the
 * permissions.php files; the application only reads it.
 *
 * @property int $id
 * @property string $name
 * @property string $module
 * @property bool $is_sensitive
 * @property list<string> $levels
 */
class Permission extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_sensitive' => 'boolean',
            'levels' => 'array',
        ];
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_permissions');
    }
}
