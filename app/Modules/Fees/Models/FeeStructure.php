<?php

namespace App\Modules\Fees\Models;

use App\Modules\Fees\Enums\FeeStructureStatus;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Platform\Approvals\Contracts\ApprovalSubject;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A fee structure (decision 112): what the students it applies to pay in an academic year, as
 * each fee head's installments. Approved by the Principal, then final.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $academic_year_id
 * @property string $name
 * @property array{classes: list<int>, streams: list<int>, mediums: list<string>, admission: string, rte: string} $applies_to
 * @property FeeStructureStatus $status
 * @property ?int $replaces_id
 * @property ?int $approved_by
 * @property ?CarbonImmutable $approved_at
 * @property ?CarbonImmutable $archived_at
 * @property-read AcademicYear $academicYear
 * @property-read ?FeeStructure $replaces
 * @property-read Collection<int, FeeStructureItem> $items
 */
class FeeStructure extends Model implements ApprovalSubject, TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'status', 'approved_by', 'approved_at', 'archived_at'];

    protected function casts(): array
    {
        return [
            'applies_to' => 'array', 'status' => FeeStructureStatus::class,
            'approved_at' => 'immutable_datetime', 'archived_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** @return BelongsTo<FeeStructure, $this> */
    public function replaces(): BelongsTo
    {
        return $this->belongsTo(FeeStructure::class, 'replaces_id');
    }

    /** @return HasMany<FeeStructureItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(FeeStructureItem::class)->orderBy('period_start')->orderBy('id');
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('archived_at'));
    }

    public function isDraft(): bool
    {
        return $this->status === FeeStructureStatus::Draft;
    }

    /** What the Principal approves: it must not change while the request waits. */
    public function approvalFingerprint(): array
    {
        return [
            'name' => $this->name,
            'applies_to' => $this->applies_to,
            'items' => $this->items()->get()->map(fn (FeeStructureItem $i) => [$i->fee_head_id, $i->label, $i->period_start->toDateString(), $i->period_end->toDateString(), $i->due_on->toDateString(), $i->amount])->all(),
        ];
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['name', 'applies_to', 'status', 'archived_at'];
    }

    public function auditLabel(): ?string
    {
        return $this->name;
    }
}
