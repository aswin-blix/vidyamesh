<?php

namespace App\Modules\SchoolSetup\Models;

use App\Modules\SchoolSetup\Models\Concerns\Archivable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A section of a class in one academic year, such as 6-A (decision 85). It keeps its year and
 * class; a new year gets new sections, so last year's are never overwritten. Archived, never
 * deleted; nothing in a closed year changes.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $academic_year_id
 * @property int $school_class_id
 * @property ?int $stream_id
 * @property string $name
 * @property ?int $shift_id
 * @property string $medium
 * @property ?int $capacity
 * @property ?int $room_id
 * @property ?CarbonImmutable $archived_at
 * @property-read AcademicYear $academicYear
 * @property-read SchoolClass $schoolClass
 * @property-read ?Stream $stream
 * @property-read ?Shift $shift
 * @property-read ?Room $room
 */
class Section extends Model implements TenantOwnedModel
{
    use Archivable;
    use BelongsToSchool;
    use HasPublicId;

    /** What every list of sections loads. */
    public const WITH = ['academicYear', 'schoolClass', 'stream', 'shift', 'room'];

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'archived_at'];

    protected function casts(): array
    {
        return ['capacity' => 'integer', 'archived_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    /** @return BelongsTo<Stream, $this> */
    public function stream(): BelongsTo
    {
        return $this->belongsTo(Stream::class);
    }

    /** @return BelongsTo<Shift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /** "Class 6 A", or "Class 11 Science A" with a stream. */
    public function label(): string
    {
        return implode(' ', array_filter([$this->schoolClass->name, $this->stream?->name, $this->name], fn (?string $part) => $part !== null && $part !== ''));
    }
}
