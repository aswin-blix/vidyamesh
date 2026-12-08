<?php

namespace App\Modules\Fees\Models;

use App\Modules\Fees\Enums\ConcessionMode;
use App\Modules\Fees\Enums\ConcessionStatus;
use App\Modules\Students\Models\StudentEnrollment;
use App\Platform\Approvals\Contracts\ApprovalSubject;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A concession given to a student for a year (decision 114): a percentage or a fixed amount off
 * each installment of one fee head, or of all but deposits, that accrues from one day to another.
 * Approved by the Principal above the workflow's amount; then final, and only ended from a day.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $student_enrollment_id
 * @property int $concession_type_id
 * @property ?int $fee_head_id
 * @property ConcessionMode $mode
 * @property string $value
 * @property CarbonImmutable $valid_from
 * @property CarbonImmutable $valid_to
 * @property string $reason
 * @property ConcessionStatus $status
 * @property int $requested_by
 * @property ?CarbonImmutable $decided_at
 * @property ?CarbonImmutable $ended_on
 * @property ?string $end_reason
 * @property CarbonImmutable $created_at
 * @property-read StudentEnrollment $enrollment
 * @property-read ConcessionType $type
 * @property-read ?FeeHead $head
 */
class StudentConcession extends Model implements ApprovalSubject, TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'status', 'decided_at', 'ended_on', 'end_reason'];

    protected function casts(): array
    {
        return [
            'mode' => ConcessionMode::class, 'value' => 'decimal:2', 'status' => ConcessionStatus::class,
            'valid_from' => 'immutable_date', 'valid_to' => 'immutable_date', 'ended_on' => 'immutable_date',
            'decided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<StudentEnrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'student_enrollment_id');
    }

    /** @return BelongsTo<ConcessionType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(ConcessionType::class, 'concession_type_id');
    }

    /** @return BelongsTo<FeeHead, $this> */
    public function head(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class, 'fee_head_id');
    }

    /** The last day whose installments it reduces. */
    public function lastDay(): CarbonImmutable
    {
        return $this->ended_on ?? $this->valid_to;
    }

    /** Whether it reduces an installment of this head that accrues on this day. */
    public function covers(FeeHead $head, CarbonImmutable $accrues): bool
    {
        return $this->status === ConcessionStatus::Approved
            && ($this->fee_head_id === null || $this->fee_head_id === $head->id)
            && $accrues->gte($this->valid_from) && $accrues->lte($this->lastDay());
    }

    /** What the Principal approves: it must not change while the request waits. */
    public function approvalFingerprint(): array
    {
        return [
            'enrollment' => $this->student_enrollment_id, 'type' => $this->concession_type_id, 'head' => $this->fee_head_id,
            'mode' => $this->mode->value, 'value' => (string) $this->value,
            'valid_from' => $this->valid_from->toDateString(), 'valid_to' => $this->valid_to->toDateString(),
        ];
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['concession_type_id', 'fee_head_id', 'mode', 'value', 'valid_from', 'valid_to', 'status', 'ended_on', 'end_reason'];
    }

    public function auditLabel(): ?string
    {
        return $this->type->name;
    }
}
