<?php

namespace App\Modules\SchoolSetup\Models;

use App\Modules\SchoolSetup\Enums\CalendarEntryKind;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A holiday, working day, event or closure of an academic year, over one or more days, for the
 * whole school or some classes (decision 89). Cancelled, never deleted; a cancelled entry and
 * anything in a closed year do not change.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $academic_year_id
 * @property CalendarEntryKind $kind
 * @property string $title
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property ?list<int> $applies_to null: the whole school; otherwise school_classes IDs
 * @property ?CarbonImmutable $cancelled_at
 * @property-read AcademicYear $academicYear
 */
class CalendarEntry extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'cancelled_at'];

    protected function casts(): array
    {
        return [
            'kind' => CalendarEntryKind::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'applies_to' => 'array',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /** For a class, or for the whole school when $classId is null (then only whole-school entries count). */
    public function appliesTo(?int $classId): bool
    {
        return $this->applies_to === null || ($classId !== null && in_array($classId, $this->applies_to, true));
    }

    public function covers(CarbonImmutable $date): bool
    {
        return $date->betweenIncluded($this->starts_on, $this->ends_on);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeInForce(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at');
    }
}
