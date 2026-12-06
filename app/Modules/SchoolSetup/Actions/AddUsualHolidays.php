<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Calendar\UsualHolidays;
use App\Modules\SchoolSetup\Enums\CalendarEntryKind;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\CalendarEntry;
use Illuminate\Support\Facades\DB;

/**
 * Adds the usual holidays of a year that the school ticked (decision 91), each for the whole
 * school, as the calendar's own form adds a holiday. One the school already has (an entry of the
 * same title on that day, or a holiday or closure of the whole school that day) is skipped.
 */
final class AddUsualHolidays
{
    public function __construct(private readonly SaveCalendar $calendar, private readonly SaveSections $sections) {}

    /**
     * The usual holidays of the year, each marked if the calendar already has it.
     *
     * @return list<array{key: string, title: string, date: string, taken: bool}>
     */
    public function offer(AcademicYear $year): array
    {
        $entries = $this->entries($year);

        return array_map(fn (array $h) => [...$h, 'taken' => $this->isTaken($h, $entries)], UsualHolidays::in($year));
    }

    /**
     * @param  list<string>  $keys
     * @return list<CalendarEntry> the holidays added
     */
    public function handle(AcademicYear $year, array $keys): array
    {
        // Refused in a closed year even when every holiday ticked is already there.
        $this->sections->assertOpen($year);

        return DB::transaction(function () use ($year, $keys) {
            $entries = $this->entries($year);
            $added = [];
            foreach (UsualHolidays::in($year) as $holiday) {
                if (! in_array($holiday['key'], $keys, true) || $this->isTaken($holiday, $entries)) {
                    continue;
                }
                $added[] = $this->calendar->add($year, [
                    'kind' => CalendarEntryKind::Holiday->value, 'title' => $holiday['title'], 'starts_on' => $holiday['date'], 'ends_on' => $holiday['date'],
                ]);
            }

            return $added;
        });
    }

    /** @return list<CalendarEntry> the year's entries not cancelled */
    private function entries(AcademicYear $year): array
    {
        return array_values(CalendarEntry::query()->where('academic_year_id', $year->id)->whereNull('cancelled_at')->get()->all());
    }

    /**
     * @param  array{title: string, date: string}  $holiday
     * @param  list<CalendarEntry>  $entries
     */
    private function isTaken(array $holiday, array $entries): bool
    {
        foreach ($entries as $entry) {
            $covers = $entry->starts_on->toDateString() <= $holiday['date'] && $entry->ends_on->toDateString() >= $holiday['date'];
            $off = in_array($entry->kind, [CalendarEntryKind::Holiday, CalendarEntryKind::Closure], true) && $entry->applies_to === null;
            if ($covers && ($off || mb_strtolower($entry->title) === mb_strtolower($holiday['title']))) {
                return true;
            }
        }

        return false;
    }
}
