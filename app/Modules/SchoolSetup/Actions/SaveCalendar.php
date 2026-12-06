<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Enums\CalendarEntryKind;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\CalendarEntry;
use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Platform\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * The school calendar of a year (decision 89): its weekly offs, and holidays, working days,
 * events and closures, each for the whole school or some classes. Entries are cancelled, never
 * deleted; a cancelled entry does not change, and nothing in a closed year changes.
 */
final class SaveCalendar
{
    public function __construct(private readonly AuditLogger $audit, private readonly SaveSections $sections) {}

    /**
     * @param  list<int>  $days  ISO weekdays, 1 Monday to 7 Sunday
     * @param  list<int>  $saturdays  which Saturdays of a month, 1 to 5
     */
    public function weeklyOffs(AcademicYear $year, array $days, array $saturdays): AcademicYear
    {
        $this->sections->assertOpen($year);
        sort($days);
        sort($saturdays);
        // Every Saturday off makes the Saturdays of a month meaningless.
        $offs = ['days' => array_values(array_unique($days)), 'saturdays' => in_array(6, $days, true) ? [] : array_values(array_unique($saturdays))];
        $old = $year->weekly_offs;
        if ($offs != $old) {
            $year->forceFill(['weekly_offs' => $offs])->save();
            $this->audit->record('school.weekly_offs_updated', $year, $old, $offs, label: $year->name);
        }

        return $year;
    }

    /** @param  array<string, mixed>  $data  validated by SaveCalendarEntryRequest */
    public function add(AcademicYear $year, array $data): CalendarEntry
    {
        $this->sections->assertOpen($year);
        $entry = new CalendarEntry(['academic_year_id' => $year->id, ...$this->attributes($year, $data)]);
        $entry->save();
        $entry->setRelation('academicYear', $year);
        $this->audit->record('school.calendar_entry_added', $entry, null, array_filter($this->values($entry), fn ($v) => $v !== null), label: $this->label($entry));

        return $entry;
    }

    /** @param  array<string, mixed>  $data  validated by SaveCalendarEntryRequest */
    public function update(CalendarEntry $entry, array $data): CalendarEntry
    {
        $this->assertChangeable($entry);
        $old = $this->values($entry);
        $entry->fill($this->attributes($entry->academicYear, $data))->save();

        $new = $this->values($entry);
        if ($changed = array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', $old)))) {
            $this->audit->record('school.calendar_entry_updated', $entry, array_intersect_key($old, array_flip($changed)), array_intersect_key($new, array_flip($changed)), label: $this->label($entry));
        }

        return $entry;
    }

    public function cancel(CalendarEntry $entry): CalendarEntry
    {
        $this->assertChangeable($entry);
        $entry->forceFill(['cancelled_at' => now()])->save();
        $this->audit->record('school.calendar_entry_cancelled', $entry, label: $this->label($entry));

        return $entry;
    }

    private function assertChangeable(CalendarEntry $entry): void
    {
        $this->sections->assertOpen($entry->academicYear);
        if ($entry->isCancelled()) {
            throw ValidationException::withMessages(['entry' => __('school_setup.calendar.cancelled')]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(AcademicYear $year, array $data): array
    {
        $start = CarbonImmutable::parse((string) $data['starts_on']);
        $end = CarbonImmutable::parse((string) ($data['ends_on'] ?? $data['starts_on']));
        if ($end->lt($start)) {
            throw ValidationException::withMessages(['ends_on' => __('school_setup.calendar.ends_before_start')]);
        }
        if ($start->lt($year->starts_on) || $end->gt($year->ends_on)) {
            throw ValidationException::withMessages(['starts_on' => __('school_setup.calendar.outside_year', ['from' => $year->starts_on->format('d/m/Y'), 'to' => $year->ends_on->format('d/m/Y')])]);
        }

        $classes = null;
        $ulids = array_values(array_unique(array_map('strval', (array) ($data['classes'] ?? []))));
        if ($ulids !== []) {
            $classes = SchoolClass::query()->active()->whereIn('ulid', $ulids)->orderBy('id')->pluck('id')->all();
            if (count($classes) !== count($ulids)) {
                throw ValidationException::withMessages(['classes' => __('school_setup.calendar.unknown_class')]);
            }
        }

        return [
            'kind' => CalendarEntryKind::from((string) $data['kind']),
            'title' => (string) $data['title'],
            'starts_on' => $start->toDateString(),
            'ends_on' => $end->toDateString(),
            'applies_to' => $classes,
        ];
    }

    private function label(CalendarEntry $entry): string
    {
        $dates = $entry->starts_on->equalTo($entry->ends_on)
            ? $entry->starts_on->format('d/m/Y')
            : $entry->starts_on->format('d/m/Y').' – '.$entry->ends_on->format('d/m/Y');

        return __('school_setup.calendar.label', ['title' => $entry->title, 'dates' => $dates]);
    }

    /** @return array<string, string|null> */
    private function values(CalendarEntry $entry): array
    {
        $classes = $entry->applies_to === null ? null
            : SchoolClass::query()->whereIn('id', $entry->applies_to)->orderBy('level')->pluck('name')->implode(', ');

        return [
            'kind' => $entry->kind->value,
            'title' => $entry->title,
            'starts_on' => $entry->starts_on->toDateString(),
            'ends_on' => $entry->ends_on->toDateString(),
            'classes' => $classes,
        ];
    }
}
