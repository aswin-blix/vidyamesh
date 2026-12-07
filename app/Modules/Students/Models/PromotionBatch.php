<?php

namespace App\Modules\Students\Models;

use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\Section;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One section's students promoted, kept back or passed out into the next year at once (decision
 * 108). Taken back as a whole, with a reason, until the new enrollments are used. Never deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $section_id
 * @property int $from_year_id
 * @property int $to_year_id
 * @property int $done_by
 * @property ?CarbonImmutable $undone_at
 * @property ?int $undone_by
 * @property ?string $undo_reason
 * @property CarbonImmutable $created_at
 * @property-read Section $section
 * @property-read AcademicYear $fromYear
 * @property-read AcademicYear $toYear
 * @property-read Collection<int, PromotionDecision> $decisions
 */
class PromotionBatch extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['undone_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Section, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function fromYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'from_year_id');
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function toYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'to_year_id');
    }

    /** @return HasMany<PromotionDecision, $this> */
    public function decisions(): HasMany
    {
        return $this->hasMany(PromotionDecision::class);
    }

    public function auditLabel(): ?string
    {
        return $this->ulid;
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['undone_at', 'undo_reason'];
    }
}
