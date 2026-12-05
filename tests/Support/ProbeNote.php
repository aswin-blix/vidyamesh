<?php

namespace Tests\Support;

use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

/**
 * A school-scoped model that exists only in tests.
 *
 * @property int $id
 * @property string $body
 */
class ProbeNote extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $fillable = ['body'];
}
