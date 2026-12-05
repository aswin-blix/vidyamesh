<?php

namespace App\Platform\Messaging\Models;

use App\Platform\Messaging\Enums\Channel;
use App\Platform\Tenancy\Concerns\BelongsToOrganization;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Rupees for one paid channel, held by a school or (school empty) by its organization.
 * Its school comes from the wallet row itself, never from a request.
 *
 * @property int $id
 * @property string $ulid
 * @property int $organization_id
 * @property ?int $school_id
 * @property Channel $channel
 * @property string $balance
 * @property ?CarbonImmutable $low_balance_notified_on
 */
class CreditWallet extends Model implements TenantOwnedModel
{
    use BelongsToOrganization;
    use HasPublicId;

    protected $fillable = ['channel'];

    protected function casts(): array
    {
        return ['channel' => Channel::class, 'low_balance_notified_on' => 'immutable_date'];
    }
}
