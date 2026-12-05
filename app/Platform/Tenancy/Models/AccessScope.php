<?php

namespace App\Platform\Tenancy\Models;

use App\Platform\Tenancy\Enums\ScopeLevel;
use Illuminate\Database\Eloquent\Model;

/**
 * The place a role is held at: the platform, one organization, or one school.
 * Its ID is the "team" in the permission tables. A platform table.
 *
 * @property int $id
 * @property ScopeLevel $level
 * @property ?int $organization_id
 * @property ?int $school_id
 */
class AccessScope extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'level' => ScopeLevel::class,
        ];
    }
}
