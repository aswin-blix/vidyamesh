<?php

namespace App\Modules\SchoolSetup\Models;

use App\Modules\SchoolSetup\Enums\AcademicYearStatus;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A school's academic year, such as 2026-27 (decision 81). Planned, then active, then closed;
 * one active year is the school's current year. Never deleted; a closed year never changes.
 *
 * @property int $id
 * @property string $ulid
 * @property int $organization_id
 * @property int $school_id
 * @property string $name
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property AcademicYearStatus $status
 * @property bool $is_current
 * @property array{days: list<int>, saturdays: list<int>} $weekly_offs ISO weekdays off, and which Saturdays of a month (decision 89)
 * @property-read Collection<int, Term> $terms
 */
class AcademicYear extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected $attributes = ['status' => 'planned', 'is_current' => false, 'weekly_offs' => '{"days":[7],"saturdays":[]}'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'status' => AcademicYearStatus::class,
            'is_current' => 'boolean',
            'weekly_offs' => 'array',
        ];
    }

    /** @return HasMany<Term, $this> */
    public function terms(): HasMany
    {
        return $this->hasMany(Term::class)->orderBy('starts_on');
    }

    public function isClosed(): bool
    {
        return $this->status === AcademicYearStatus::Closed;
    }
}
