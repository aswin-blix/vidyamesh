<?php

namespace App\Platform\Tenancy\Models;

use App\Platform\Tenancy\Enums\DomainKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A host name that leads to an organization or a school. A platform table:
 * the application role can read it, only the platform role can write it.
 *
 * @property int $id
 * @property string $host
 * @property int $organization_id
 * @property ?int $school_id
 * @property DomainKind $kind
 * @property bool $is_primary
 * @property ?Carbon $verified_at
 * @property ?string $verification_token
 */
class Domain extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['verification_token'];

    protected function casts(): array
    {
        return [
            'kind' => DomainKind::class,
            'is_primary' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }
}
