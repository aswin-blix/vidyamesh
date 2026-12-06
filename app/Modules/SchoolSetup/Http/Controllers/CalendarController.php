<?php

namespace App\Modules\SchoolSetup\Http\Controllers;

use App\Modules\SchoolSetup\Actions\AddUsualHolidays;
use App\Modules\SchoolSetup\Actions\SaveCalendar;
use App\Modules\SchoolSetup\Calendar\WorkingDays;
use App\Modules\SchoolSetup\Http\Requests\AddUsualHolidaysRequest;
use App\Modules\SchoolSetup\Http\Requests\SaveCalendarEntryRequest;
use App\Modules\SchoolSetup\Http\Requests\SaveWeeklyOffsRequest;
use App\Modules\SchoolSetup\Http\YearChoice;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\CalendarEntry;
use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\SchoolSetup\Models\Term;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The school calendar of each year (decision 89): its entries by date, cancelled ones marked, with
 * the weekly offs and the working days of the year and each term, for the whole school or, with
 * `?class=`, for one class.
 */
class CalendarController
{
    public function index(Request $request, AddUsualHolidays $usual): JsonResponse
    {
        $choice = YearChoice::from($request);
        $year = $choice->chosen;
        $meta = $choice->meta();
        if ($year === null) {
            return response()->json(['data' => [], 'meta' => $meta]);
        }

        $class = $request->filled('class') ? (SchoolClass::query()->where('ulid', (string) $request->query('class'))->first() ?? abort(404)) : null;
        $entries = CalendarEntry::query()->where('academic_year_id', $year->id)->orderBy('starts_on')->orderBy('ends_on')->orderBy('id')->get();
        $classes = SchoolClass::query()->whereIn('id', $entries->pluck('applies_to')->filter()->flatten()->unique()->all())->get()->keyBy('id');
        $days = WorkingDays::of($year);
        $year->load('terms');

        return response()->json([
            'data' => $entries->map(fn (CalendarEntry $e) => $this->entry($e, $classes))->all(),
            'meta' => [
                ...$meta,
                'weekly_offs' => $year->weekly_offs,
                'class' => $class?->ulid,
                'usual_holidays' => $usual->offer($year),
                'working_days' => [
                    'year' => $days->count(classId: $class?->id),
                    'terms' => $year->terms->map(fn (Term $t) => ['name' => $t->name, 'days' => $days->count($t->starts_on, $t->ends_on, $class?->id)])->all(),
                ],
            ],
        ]);
    }

    public function weeklyOffs(SaveWeeklyOffsRequest $request, string $year, SaveCalendar $save): JsonResponse
    {
        $saved = $save->weeklyOffs($this->year($year), array_values(array_map('intval', (array) $request->validated('days'))), array_values(array_map('intval', (array) $request->validated('saturdays'))));

        return response()->json(['data' => $saved->weekly_offs]);
    }

    public function store(SaveCalendarEntryRequest $request, string $year, SaveCalendar $save): JsonResponse
    {
        return response()->json(['data' => $this->entry($save->add($this->year($year), $request->validated()))], 201);
    }

    /** The usual holidays of the year that the school ticked (decision 91). */
    public function usualHolidays(AddUsualHolidaysRequest $request, string $year, AddUsualHolidays $add): JsonResponse
    {
        $added = $add->handle($this->year($year), array_values(array_map('strval', (array) $request->validated('keys'))));

        return response()->json(['data' => array_map(fn (CalendarEntry $e) => $this->entry($e), $added)], 201);
    }

    public function update(SaveCalendarEntryRequest $request, string $entry, SaveCalendar $save): JsonResponse
    {
        return response()->json(['data' => $this->entry($save->update($this->find($entry), $request->validated()))]);
    }

    public function cancel(string $entry, SaveCalendar $save): JsonResponse
    {
        return response()->json(['data' => $this->entry($save->cancel($this->find($entry)))]);
    }

    private function year(string $ulid): AcademicYear
    {
        return AcademicYear::query()->where('ulid', $ulid)->firstOrFail();
    }

    private function find(string $ulid): CalendarEntry
    {
        return CalendarEntry::query()->with('academicYear')->where('ulid', $ulid)->firstOrFail();
    }

    /**
     * @param  ?Collection<int, SchoolClass>  $classes  by ID, when already loaded
     * @return array<string, mixed>
     */
    private function entry(CalendarEntry $entry, ?Collection $classes = null): array
    {
        $for = null;
        if ($entry->applies_to !== null) {
            $classes ??= SchoolClass::query()->whereIn('id', $entry->applies_to)->get()->keyBy('id');
            $for = collect($entry->applies_to)->map(fn (int $id) => $classes->get($id))->filter()->sortBy('level')
                ->map(fn (SchoolClass $c) => ['id' => $c->ulid, 'name' => $c->name])->values()->all();
        }

        return [
            'id' => $entry->ulid,
            'kind' => $entry->kind->value,
            'title' => $entry->title,
            'starts_on' => $entry->starts_on->toDateString(),
            'ends_on' => $entry->ends_on->toDateString(),
            'classes' => $for,
            'cancelled' => $entry->isCancelled(),
        ];
    }
}
