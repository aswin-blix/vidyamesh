<?php

namespace App\Modules\Staff\Models;

use App\Modules\SchoolSetup\Models\Batch;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\SchoolSetup\Models\Subject;
use App\Modules\Staff\Enums\AllocationKind;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who teaches what in a year (decision 102): the class teacher of a section, the teacher of a
 * subject in a section, or the teacher of a batch. Ended, not changed or deleted, so the year
 * keeps who taught when; nothing in a closed year changes.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $academic_year_id
 * @property AllocationKind $kind
 * @property ?int $section_id
 * @property ?int $subject_id
 * @property ?int $batch_id
 * @property int $staff_id
 * @property ?CarbonImmutable $ended_at
 * @property ?int $ended_by
 * @property CarbonImmutable $created_at
 * @property-read Staff $staff
 * @property-read ?Section $section
 * @property-read ?Subject $subject
 * @property-read ?Batch $batch
 */
class TeachingAllocation extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'ended_at', 'ended_by'];

    protected function casts(): array
    {
        return ['kind' => AllocationKind::class, 'ended_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('ended_at'));
    }

    /** @return BelongsTo<Staff, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    /** @return BelongsTo<Section, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<Batch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function auditLabel(): string
    {
        $this->loadMissing(['staff', 'section.schoolClass', 'section.stream', 'subject', 'batch']);
        $what = match ($this->kind) {
            AllocationKind::ClassTeacher => __('staff.allocation.audit.class_teacher', ['section' => $this->section?->label()]),
            AllocationKind::Subject => __('staff.allocation.audit.subject', ['subject' => $this->subject?->name, 'section' => $this->section?->label()]),
            AllocationKind::Batch => __('staff.allocation.audit.batch', ['batch' => $this->batch?->name]),
        };

        return "{$this->staff->full_name}: {$what}";
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['kind', 'section_id', 'subject_id', 'batch_id', 'staff_id', 'ended_at'];
    }
}
