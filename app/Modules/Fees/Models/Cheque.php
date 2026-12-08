<?php

namespace App\Modules\Fees\Models;

use App\Modules\SchoolSetup\Models\BankAccount;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A cheque or demand draft in the register (decision 122; document 10, Section 5): written with
 * its payment, in hand until deposited into a bank account of the entity, then cleared or
 * bounced; returned when its receipt is cancelled while still in hand. Its number is the
 * payment's reference. Only `Cheques` (and `Payments`, which writes it) change it, a step at a
 * time; it is never deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $payment_id
 * @property ?string $bank_name
 * @property CarbonImmutable $cheque_date
 * @property string $status
 * @property ?CarbonImmutable $deposited_on
 * @property ?int $deposit_bank_account_id
 * @property ?int $deposited_by
 * @property ?CarbonImmutable $cleared_on
 * @property ?CarbonImmutable $bounced_on
 * @property ?string $bounce_reason
 * @property ?int $bounce_charge_demand_id
 * @property ?int $settled_by
 * @property CarbonImmutable $created_at
 * @property-read Payment $payment
 * @property-read ?BankAccount $depositAccount
 * @property-read ?FeeDemand $bounceCharge
 */
class Cheque extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    public const RECEIVED = 'received';

    public const DEPOSITED = 'deposited';

    public const CLEARED = 'cleared';

    public const BOUNCED = 'bounced';

    public const RETURNED = 'returned';

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return [
            'cheque_date' => 'immutable_date', 'deposited_on' => 'immutable_date', 'cleared_on' => 'immutable_date', 'bounced_on' => 'immutable_date',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<BankAccount, $this> */
    public function depositAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'deposit_bank_account_id');
    }

    /** @return BelongsTo<FeeDemand, $this> */
    public function bounceCharge(): BelongsTo
    {
        return $this->belongsTo(FeeDemand::class, 'bounce_charge_demand_id');
    }
}
