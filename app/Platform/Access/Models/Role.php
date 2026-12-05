<?php

namespace App\Platform\Access\Models;

use App\Platform\Tenancy\Enums\ScopeLevel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A role at one scope: the platform's, an organization's, or a school's.
 * Level, organization and school are filled from the access scope by the
 * database; row-level security decides who sees and changes it.
 *
 * @property int $id
 * @property string $ulid
 * @property int $access_scope_id
 * @property ScopeLevel $level
 * @property ?int $organization_id
 * @property ?int $school_id
 * @property ?string $template_key
 * @property ?string $template_hash
 * @property string $name
 * @property ?string $description
 * @property bool $requires_two_factor
 * @property-read Collection<int, Permission> $permissions
 * @property-read int|null $assignments_count
 */
class Role extends Model
{
    use HasPublicId;

    protected $fillable = ['access_scope_id', 'template_key', 'template_hash', 'name', 'description', 'requires_two_factor'];

    protected function casts(): array
    {
        return [
            'level' => ScopeLevel::class,
            'requires_two_factor' => 'boolean',
        ];
    }

    /** @return BelongsToMany<Permission, $this> */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions');
    }

    /** @return HasMany<RoleAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(RoleAssignment::class);
    }

    /** A default role copied from a template: it can be edited but not deleted. */
    public function isFromTemplate(): bool
    {
        return $this->template_key !== null;
    }

    /** @return list<string> */
    public function permissionNames(): array
    {
        $names = $this->permissions->map(fn (Permission $permission): string => $permission->name)->all();
        sort($names);

        return $names;
    }
}
