<?php

namespace App\Modules\Fees\Models;

use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money settling a due (decision 118): from a payment, or from the student's advance balance.
 * `before_accrual`: the due had not reached its accrual date, so the money was held as Fees
 * Received in Advance until it did. Never changed or deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property ?int $payment_id
 * @property ?int $advance_entry_id
 * @property int $fee_demand_id
 * @property int $student_id
 * @property string $amount
 * @property bool $before_accrual
 * @property ?int $reverses_allocation_id the allocation this row takes back, with the opposite amount (decision 121)
 * @property CarbonImmutable $created_at
 * @property-read ?Payment $payment
 * @property-read ?StudentAdvanceEntry $advanceEntry
 * @property-read FeeDemand $demand
 */
class PaymentAllocation extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'before_accrual' => 'boolean', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<StudentAdvanceEntry, $this> */
    public function advanceEntry(): BelongsTo
    {
        return $this->belongsTo(StudentAdvanceEntry::class, 'advance_entry_id');
    }

    /** @return BelongsTo<FeeDemand, $this> */
    public function demand(): BelongsTo
    {
        return $this->belongsTo(FeeDemand::class, 'fee_demand_id');
    }

    /** Whether its money is in the books: its payment's, or its advance debit's. */
    public function inBooks(): bool
    {
        $from = $this->payment_id !== null ? $this->payment : $this->advanceEntry;

        return $from !== null && $from->in_books;
    }
}
