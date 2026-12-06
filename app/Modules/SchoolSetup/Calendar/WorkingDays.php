<?php

namespace App\Modules\SchoolSetup\Calendar;

use App\Modules\SchoolSetup\Enums\CalendarEntryKind;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\CalendarEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Whether the school is open on a day of an academic year, and how many days it is open
 * (decision 89). In order: a closure closes it; a working day opens it; a holiday closes it; a
 * weekly off closes it; otherwise it is open. Events change nothing. For a class, the entries
 * for that class count as well as the whole school's; for the whole school, only the latter.
 */
final class WorkingDays
{
    /** @param  Collection<int, CalendarEntry>  $entries  the year's entries in force */
    private function __construct(private readonly AcademicYear $year, private readonly Collection $entries) {}

    public static function of(AcademicYear $year): self
    {
        return new self($year, CalendarEntry::query()->inForce()->where('academic_year_id', $year->id)->where('kind', '<>', CalendarEntryKind::Event)->get());
    }

    public function isOpen(CarbonImmutable $date, ?int $classId = null): bool
    {
        if (! $date->betweenIncluded($this->year->starts_on, $this->year->ends_on)) {
            return false;
        }
        $on = $this->entries->filter(fn (CalendarEntry $e) => $e->covers($date) && $e->appliesTo($classId))->map(fn (CalendarEntry $e) => $e->kind);

        return match (true) {
            $on->contains(CalendarEntryKind::Closure) => false,
            $on->contains(CalendarEntryKind::WorkingDay) => true,
            $on->contains(CalendarEntryKind::Holiday) => false,
            default => ! self::isWeeklyOff($this->year->weekly_offs, $date),
        };
    }

    /** Open days from one date to another, both included, inside the year. */
    public function count(?CarbonImmutable $from = null, ?CarbonImmutable $to = null, ?int $classId = null): int
    {
        $day = ($from === null || $from->lessThan($this->year->starts_on)) ? $this->year->starts_on : $from;
        $last = ($to === null || $to->greaterThan($this->year->ends_on)) ? $this->year->ends_on : $to;
        $open = 0;
        for (; $day->lessThanOrEqualTo($last); $day = $day->addDay()) {
            $open += $this->isOpen($day, $classId) ? 1 : 0;
        }

        return $open;
    }

    /** @param  array{days?: list<int>, saturdays?: list<int>}  $offs */
    public static function isWeeklyOff(array $offs, CarbonImmutable $date): bool
    {
        return in_array($date->isoWeekday(), $offs['days'] ?? [], true)
            || ($date->isSaturday() && in_array((int) ceil($date->day / 7), $offs['saturdays'] ?? [], true));
    }
}
