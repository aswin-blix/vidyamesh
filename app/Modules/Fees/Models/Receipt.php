<?php

namespace App\Modules\Fees\Models;

use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\Students\Models\Student;
use App\Platform\Documents\Models\GeneratedDocument;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The receipt for a payment (decision 120; document 10, Section 3.6): numbered in its legal
 * entity's series for the financial year, printed through the document engine, which keeps what
 * it printed and its verification code. Never changed or deleted; cancelling it (part B) changes
 * only its status, once an asked cancellation is approved (decision 121).
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $payment_id
 * @property int $student_id
 * @property int $legal_entity_id
 * @property string $financial_year
 * @property string $receipt_no
 * @property string $amount
 * @property int $generated_document_id
 * @property string $status
 * @property ?int $issued_by
 * @property CarbonImmutable $issued_at
 * @property-read Payment $payment
 * @property-read Student $student
 * @property-read LegalEntity $legalEntity
 * @property-read GeneratedDocument $document
 */
class Receipt extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    public const ISSUED = 'issued';

    public const CANCELLED = 'cancelled';

    public $timestamps = false;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'issued_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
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

    /** @return HasMany<ReceiptCancellation, $this> */
    public function cancellations(): HasMany
    {
        return $this->hasMany(ReceiptCancellation::class);
    }

    /** @return BelongsTo<GeneratedDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(GeneratedDocument::class, 'generated_document_id');
    }
}
