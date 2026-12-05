<?php

namespace App\Platform\Messaging\Models;

use App\Platform\Tenancy\Concerns\BelongsToOrganization;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a wallet's ledger. Never changed or deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property ?int $school_id
 * @property int $credit_wallet_id
 * @property string $kind
 * @property int $units
 * @property string $amount
 * @property string $balance_after
 * @property ?int $message_id
 * @property ?int $message_batch_id
 * @property ?string $note
 * @property ?int $created_by
 * @property CarbonImmutable $created_at
 * @property-read CreditWallet $wallet
 */
class CreditTransaction extends Model implements TenantOwnedModel
{
    use BelongsToOrganization;
    use HasPublicId;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['units' => 'integer', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<CreditWallet, $this> */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(CreditWallet::class, 'credit_wallet_id');
    }
}
