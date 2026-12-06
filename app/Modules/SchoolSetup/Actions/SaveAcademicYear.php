<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Enums\AcademicYearStatus;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\CalendarEntry;
use App\Modules\SchoolSetup\Models\Term;
use App\Platform\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PDOException;

/**
 * Adds or changes an academic year together with its terms, and logs what changed (decision 81).
 * The database refuses overlaps, a closed year's changes and a removed term after activation as well;
 * these checks give the person a clear message first.
 */
final class SaveAcademicYear
{
    /** A year may be longer than twelve months (a change of calendar), but not without limit. */
    public const MAX_MONTHS = 18;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  validated by SaveAcademicYearRequest
     */
    public function handle(?AcademicYear $year, array $data): AcademicYear
    {
        $adding = $year === null;
        $year ??= new AcademicYear;
        if ($year->isClosed()) {
            throw ValidationException::withMessages(['year' => __('school_setup.year_closed')]);
        }

        $name = (string) $data['name'];
        $start = CarbonImmutable::parse((string) $data['starts_on']);
        $end = CarbonImmutable::parse((string) $data['ends_on']);
        $this->checkYear($year, $name, $start, $end);

        /** @var Collection<int, Term> $saved */
        $saved = $adding ? new Collection : $year->terms;
        $terms = isset($data['terms']) && is_array($data['terms'])
            ? array_map(fn ($t) => [
                'id' => is_array($t) && isset($t['id']) ? (string) $t['id'] : null,
                'name' => is_array($t) ? (string) $t['name'] : '',
                'starts_on' => is_array($t) ? (string) $t['starts_on'] : '',
                'ends_on' => is_array($t) ? (string) $t['ends_on'] : '',
            ], array_values($data['terms']))
            : $saved->map(fn (Term $t) => ['id' => $t->ulid, 'name' => $t->name, 'starts_on' => $t->starts_on->toDateString(), 'ends_on' => $t->ends_on->toDateString()])->values()->all();
        $removed = $this->checkTerms($year, $saved, $terms, $start, $end);

        $old = $adding ? null : $this->values($year);
        $year->fill(['name' => $name, 'starts_on' => $start, 'ends_on' => $end]);

        try {
            DB::transaction(function () use ($year, $saved, $terms, $removed) {
                $year->save();
                $removed->each(fn (Term $t) => $t->delete());
                foreach ($terms as $values) {
                    $term = isset($values['id']) ? $saved->firstWhere('ulid', $values['id']) : null;
                    $term ??= new Term(['academic_year_id' => $year->id]);
                    $term->fill(['name' => $values['name'], 'starts_on' => $values['starts_on'], 'ends_on' => $values['ends_on']])->save();
                }
            });
        } catch (PDOException $e) {
            // Someone else saved a year in the same moment: the database had the last word.
            throw match (true) {
                str_contains($e->getMessage(), 'academic_years_name_unique') => ValidationException::withMessages(['name' => __('school_setup.year_name_taken')]),
                str_contains($e->getMessage(), 'academic_years_no_overlap') => ValidationException::withMessages(['starts_on' => __('school_setup.year_overlaps_other')]),
                default => $e,
            };
        }

        $year->load('terms');
        $new = $this->values($year);
        if ($adding) {
            $this->audit->record('school.academic_year_added', $year, null, array_filter($new), label: $year->name);
        } elseif ($changed = array_keys(array_diff_assoc($new, (array) $old))) {
            $this->audit->record('school.academic_year_updated', $year,
                array_intersect_key((array) $old, array_flip($changed)), array_intersect_key($new, array_flip($changed)), label: $year->name);
        }

        return $year;
    }

    private function checkYear(AcademicYear $year, string $name, CarbonImmutable $start, CarbonImmutable $end): void
    {
        if ($end->gt($start->addMonthsNoOverflow(self::MAX_MONTHS))) {
            throw ValidationException::withMessages(['ends_on' => __('school_setup.year_too_long', ['months' => self::MAX_MONTHS])]);
        }

        $others = AcademicYear::query()->when($year->exists, fn ($q) => $q->whereKeyNot($year->id))->get();
        if ($others->contains(fn (AcademicYear $o) => mb_strtolower($o->name) === mb_strtolower($name))) {
            throw ValidationException::withMessages(['name' => __('school_setup.year_name_taken')]);
        }
        $overlap = $others->first(fn (AcademicYear $o) => $o->starts_on->lte($end) && $o->ends_on->gte($start));
        if ($overlap !== null) {
            throw ValidationException::withMessages(['starts_on' => __('school_setup.year_overlaps', ['name' => $overlap->name])]);
        }
        // The calendar's entries stay inside their year (decision 89).
        $outside = ! $year->exists ? null : CalendarEntry::query()->inForce()->where('academic_year_id', $year->id)
            ->where(fn ($q) => $q->where('starts_on', '<', $start->toDateString())->orWhere('ends_on', '>', $end->toDateString()))->orderBy('starts_on')->first();
        if ($outside !== null) {
            throw ValidationException::withMessages(['starts_on' => __('school_setup.calendar.year_dates_used', ['title' => $outside->title])]);
        }
    }

    /**
     * @param  Collection<int, Term>  $saved
     * @param  array<int, array{id: ?string, name: string, starts_on: string, ends_on: string}>  $terms
     * @return Collection<int, Term> the saved terms left out, to remove
     */
    private function checkTerms(AcademicYear $year, Collection $saved, array $terms, CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        foreach ($terms as $i => $term) {
            if (isset($term['id']) && ! $saved->contains('ulid', $term['id'])) {
                throw ValidationException::withMessages(["terms.{$i}.name" => __('school_setup.term_unknown')]);
            }
            if ($term['starts_on'] < $start->toDateString() || $term['ends_on'] > $end->toDateString()) {
                throw ValidationException::withMessages(["terms.{$i}.starts_on" => __('school_setup.term_outside_year', ['name' => $term['name']])]);
            }
        }

        $byStart = $terms;
        usort($byStart, fn ($a, $b) => strcmp($a['starts_on'], $b['starts_on']));
        for ($i = 1; $i < count($byStart); $i++) {
            if ($byStart[$i]['starts_on'] <= $byStart[$i - 1]['ends_on']) {
                $index = array_search($byStart[$i], $terms, true);
                throw ValidationException::withMessages(["terms.{$index}.starts_on" => __('school_setup.term_overlaps', ['name' => $byStart[$i]['name'], 'other' => $byStart[$i - 1]['name']])]);
            }
        }

        $kept = array_filter(array_column($terms, 'id'));
        $removed = $saved->reject(fn (Term $t) => in_array($t->ulid, $kept, true))->values();
        if ($removed->isNotEmpty() && $year->exists && $year->status !== AcademicYearStatus::Planned) {
            throw ValidationException::withMessages(['terms' => __('school_setup.term_remove_after_activation', ['name' => $removed->first()->name])]);
        }

        return $removed;
    }

    /** @return array<string, string> */
    private function values(AcademicYear $year): array
    {
        return [
            'name' => $year->name,
            'starts_on' => $year->starts_on->toDateString(),
            'ends_on' => $year->ends_on->toDateString(),
            'terms' => $year->terms->map(fn (Term $t) => "{$t->name}: {$t->starts_on->toDateString()} – {$t->ends_on->toDateString()}")->implode('; '),
        ];
    }
}
