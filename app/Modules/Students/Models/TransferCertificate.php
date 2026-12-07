<?php

namespace App\Modules\Students\Models;

use App\Modules\Students\Enums\TcStatus;
use App\Modules\Students\Support\TransferCertificateData;
use App\Platform\Approvals\Contracts\ApprovalSubject;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Documents\Models\GeneratedDocument;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A transfer certificate (decision 107): asked for, approved by the Principal, issued with its
 * number and PDF, and perhaps cancelled. The issued and cancelled ones are the TC register.
 * Never deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $student_id
 * @property int $student_enrollment_id
 * @property string $language en, ta or hi
 * @property TcStatus $status
 * @property CarbonImmutable $last_attended_on
 * @property CarbonImmutable $applied_on
 * @property string $reason
 * @property ?string $going_to
 * @property string $conduct
 * @property string $promotion yes, no or results_awaited
 * @property ?int $working_days
 * @property ?int $days_present
 * @property ?string $remarks
 * @property array<string, mixed> $details what the records said when it was asked for, as printed
 * @property ?string $tc_no
 * @property ?CarbonImmutable $issued_on
 * @property ?int $generated_document_id
 * @property int $requested_by
 * @property ?CarbonImmutable $decided_at
 * @property ?string $cancel_reason
 * @property ?int $cancel_requested_by
 * @property ?CarbonImmutable $cancelled_at
 * @property CarbonImmutable $created_at
 * @property-read Student $student
 * @property-read StudentEnrollment $enrollment
 * @property-read ?GeneratedDocument $document
 */
class TransferCertificate extends Model implements ApprovalSubject, TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    public const PROMOTION = ['yes', 'no', 'results_awaited'];

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return [
            'status' => TcStatus::class,
            'details' => 'array',
            'last_attended_on' => 'immutable_date',
            'applied_on' => 'immutable_date',
            'issued_on' => 'immutable_date',
            'working_days' => 'integer',
            'days_present' => 'integer',
            'decided_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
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

    /** @return BelongsTo<GeneratedDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(GeneratedDocument::class, 'generated_document_id');
    }

    /**
     * While it waits to be issued, the draft as the records give it now: if a name, date, parent
     * or class changes before the Principal decides, the request is out of date (document 09,
     * Section 5: the draft is frozen at approval). A cancellation depends only on its status.
     *
     * @return array<string, mixed>
     */
    public function approvalFingerprint(): array
    {
        if ($this->status !== TcStatus::Pending) {
            return ['status' => $this->status->value];
        }

        return ['status' => $this->status->value, 'details' => app(TransferCertificateData::class)->records($this)];
    }

    public function auditSubjectType(): string
    {
        return 'transfer_certificate';
    }

    public function auditLabel(): ?string
    {
        return $this->tc_no ?? $this->ulid;
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['status', 'tc_no', 'issued_on', 'cancel_reason'];
    }
}
