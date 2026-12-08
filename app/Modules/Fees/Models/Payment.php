<?php

namespace App\Modules\Fees\Models;

use App\Modules\Fees\Enums\PaymentMode;
use App\Modules\Guardians\Models\Guardian;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\Students\Models\Student;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Money received for one legal entity, from one student or a family (decision 118; document 10,
 * Section 3.5), with the dues it settled and what it left in the advance balance. Written only by
 * `Payments`; never changed or deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $legal_entity_id
 * @property int $student_id
 * @property ?int $payer_guardian_id
 * @property string $amount
 * @property PaymentMode $mode
 * @property ?int $bank_account_id
 * @property ?string $reference_no
 * @property CarbonImmutable $received_on
 * @property string $idempotency_key
 * @property ?string $remarks
 * @property bool $in_books
 * @property ?int $collected_by
 * @property ?int $cashier_session_id the counter session it was taken in (decision 120)
 * @property CarbonImmutable $created_at
 * @property-read LegalEntity $legalEntity
 * @property-read Student $student
 * @property-read ?Guardian $payer
 * @property-read ?BankAccount $bankAccount
 * @property-read Collection<int, PaymentAllocation> $allocations
 * @property-read Collection<int, StudentAdvanceEntry> $advanceEntries
 * @property-read ?Receipt $receipt
 * @property-read ?PaymentReversal $reversal
 * @property-read ?Cheque $cheque
 * @property-read ?CashierSession $cashierSession
 */
class Payment extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'mode' => PaymentMode::class, 'received_on' => 'immutable_date', 'in_books' => 'boolean', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<Guardian, $this> */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(Guardian::class, 'payer_guardian_id');
    }

    /** @return BelongsTo<BankAccount, $this> */
    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    /** @return HasMany<PaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class)->orderBy('id');
    }

    /** @return HasMany<StudentAdvanceEntry, $this> */
    public function advanceEntries(): HasMany
    {
        return $this->hasMany(StudentAdvanceEntry::class)->orderBy('id');
    }

    /** @return HasOne<Receipt, $this> */
    public function receipt(): HasOne
    {
        return $this->hasOne(Receipt::class);
    }

    /**
     * Set when its receipt was cancelled or its cheque bounced, and the money taken back (decisions 121 and 122).
     *
     * @return HasOne<PaymentReversal, $this>
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(PaymentReversal::class);
    }

    /**
     * The payment's place in the cheque register, when it was by cheque or draft (decision 122).
     *
     * @return HasOne<Cheque, $this>
     */
    public function cheque(): HasOne
    {
        return $this->hasOne(Cheque::class);
    }

    /** @return BelongsTo<CashierSession, $this> */
    public function cashierSession(): BelongsTo
    {
        return $this->belongsTo(CashierSession::class);
    }
}
