<?php

namespace App\Modules\Fees\Models;

use App\Modules\Fees\Enums\AdvanceEntryKind;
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

/**
 * A movement of a student's advance balance with one legal entity (decision 118): a credit of
 * what a payment left over, or a debit of the balance applied to dues. `balance_after` follows
 * the entry before it, never below nothing (the database checks). Never changed or deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $student_id
 * @property int $legal_entity_id
 * @property AdvanceEntryKind $kind
 * @property string $amount
 * @property ?int $payment_id
 * @property string $balance_after
 * @property bool $in_books
 * @property ?int $created_by
 * @property CarbonImmutable $created_at
 * @property-read Student $student
 * @property-read LegalEntity $legalEntity
 * @property-read ?Payment $payment
 * @property-read Collection<int, PaymentAllocation> $allocations
 */
class StudentAdvanceEntry extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['kind' => AdvanceEntryKind::class, 'amount' => 'decimal:2', 'balance_after' => 'decimal:2', 'in_books' => 'boolean', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return HasMany<PaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'advance_entry_id')->orderBy('id');
    }
}
