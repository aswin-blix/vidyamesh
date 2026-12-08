<?php

namespace App\Modules\Fees\Models;

use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A payment taken back when its receipt was cancelled (decision 121) or its cheque bounced
 * (decision 122): its allocations reversed by
 * rows of the opposite sign, the advance it left reversed, its journal entries reversed on this
 * day. One a payment; never changed or deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $payment_id
 * @property ?int $receipt_cancellation_id
 * @property ?int $cheque_id
 * @property CarbonImmutable $reversed_on
 * @property int $created_by
 * @property CarbonImmutable $created_at
 * @property-read Payment $payment
 * @property-read ?ReceiptCancellation $cancellation
 * @property-read ?Cheque $cheque
 */
class PaymentReversal extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['reversed_on' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<ReceiptCancellation, $this> */
    public function cancellation(): BelongsTo
    {
        return $this->belongsTo(ReceiptCancellation::class, 'receipt_cancellation_id');
    }

    /** @return BelongsTo<Cheque, $this> */
    public function cheque(): BelongsTo
    {
        return $this->belongsTo(Cheque::class);
    }
}
