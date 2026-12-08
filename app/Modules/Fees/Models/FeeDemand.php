<?php

namespace App\Modules\Fees\Models;

use App\Modules\Fees\Enums\AdjustmentKind;
use App\Modules\Fees\Enums\DemandSource;
use App\Modules\Fees\Enums\DemandStatus;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentEnrollment;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What a student owes for one installment (decision 116; document 10, Section 3): raised from
 * their fee plans, reduced by adjustments, and put in the books when its accrual date comes.
 * Written only by `Demands`. What it is for and its amount never change; one no longer charged
 * is cancelled while nothing is paid on it. Never deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $student_id
 * @property int $student_enrollment_id
 * @property int $academic_year_id
 * @property int $fee_head_id
 * @property int $legal_entity_id
 * @property string $label
 * @property ?CarbonImmutable $period_start
 * @property ?CarbonImmutable $period_end
 * @property CarbonImmutable $accrual_on
 * @property CarbonImmutable $due_on
 * @property string $amount
 * @property string $adjusted_amount
 * @property string $paid_amount
 * @property DemandSource $source
 * @property string $source_type
 * @property int $source_id
 * @property DemandStatus $status
 * @property ?CarbonImmutable $accrued_at
 * @property ?int $accrual_entry_id
 * @property ?CarbonImmutable $cancelled_at
 * @property ?string $cancel_reason
 * @property CarbonImmutable $created_at
 * @property-read Student $student
 * @property-read StudentEnrollment $enrollment
 * @property-read FeeHead $head
 * @property-read LegalEntity $legalEntity
 * @property-read AcademicYear $academicYear
 * @property-read Collection<int, DemandAdjustment> $adjustments
 * @property-read Collection<int, DemandWaiver> $waivers
 * @property-read Collection<int, PaymentAllocation> $allocations
 */
class FeeDemand extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return [
            'period_start' => 'immutable_date', 'period_end' => 'immutable_date', 'accrual_on' => 'immutable_date', 'due_on' => 'immutable_date',
            'amount' => 'decimal:2', 'adjusted_amount' => 'decimal:2', 'paid_amount' => 'decimal:2',
            'source' => DemandSource::class, 'status' => DemandStatus::class,
            'accrued_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<StudentEnrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'student_enrollment_id');
    }

    /** @return BelongsTo<FeeHead, $this> */
    public function head(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class, 'fee_head_id');
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /** @return HasMany<DemandAdjustment, $this> */
    public function adjustments(): HasMany
    {
        return $this->hasMany(DemandAdjustment::class)->orderBy('id');
    }

    /** @return HasMany<DemandWaiver, $this> */
    public function waivers(): HasMany
    {
        return $this->hasMany(DemandWaiver::class)->orderBy('id');
    }

    /** @return HasMany<PaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class)->orderBy('id');
    }

    /** What is still to pay. */
    public function outstanding(): string
    {
        return (string) BigDecimal::of($this->amount)->minus($this->adjusted_amount)->minus($this->paid_amount)->toScale(2);
    }

    /**
     * The adjustments in force: those not reversed, and not reversals.
     *
     * @return Collection<int, DemandAdjustment>
     */
    public function liveAdjustments(): Collection
    {
        $reversed = $this->adjustments->whereNotNull('reverses_id')->pluck('reverses_id')->all();

        return $this->adjustments->filter(fn (DemandAdjustment $a) => $a->kind !== AdjustmentKind::Reversal && ! in_array($a->id, $reversed, true))->values();
    }
}
