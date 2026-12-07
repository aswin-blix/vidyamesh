<?php

namespace App\Modules\Students\Actions;

use App\Modules\SchoolSetup\Models\House;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\Students\Enums\EnrollmentStatus;
use App\Modules\Students\Enums\Gender;
use App\Modules\Students\Enums\RollRule;
use App\Modules\Students\Models\StudentEnrollment;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A section's students at once (decision 92): numbering the roll by a rule, filling in houses so
 * they stay balanced, and setting everyone's subject choices. Each student's change goes through
 * ChangeEnrollment, so it is checked and written to their history the same way.
 */
final class ChangeSection
{
    public function __construct(private readonly ChangeEnrollment $change) {}

    /** @return Collection<int, StudentEnrollment> the section's enrolled students, with their profile */
    public function students(Section $section): Collection
    {
        return StudentEnrollment::query()->with(['student', 'house', 'academicYear'])
            ->where('section_id', $section->id)->where('status', EnrollmentStatus::Enrolled->value)->get();
    }

    /**
     * The section's students for the year, as its list shows them: studying, or promoted, kept
     * back or passed out at its end (decision 108). Only the enrolled ones change.
     *
     * @return Collection<int, StudentEnrollment>
     */
    public function inClass(Section $section): Collection
    {
        return StudentEnrollment::query()->with(['student', 'house', 'academicYear'])
            ->where('section_id', $section->id)->whereIn('status', EnrollmentStatus::inClass())->get();
    }

    /** Gives 1 onward to every enrolled student of the section, in the rule's order. Answers how many numbers changed. */
    public function numberRoll(Section $section, RollRule $rule, int $userId): int
    {
        $this->assertOpen($section);
        $reason = __("students.enrollment.roll_reason.{$rule->value}");

        return DB::transaction(function () use ($section, $rule, $userId, $reason) {
            $students = $this->ordered($this->students($section), $rule);
            $old = $students->mapWithKeys(fn (StudentEnrollment $e) => [$e->id => $e->roll_no])->all();
            // Empty the section's numbers first, so a number can move from one student to another.
            foreach ($students as $enrollment) {
                if ($enrollment->roll_no !== null) {
                    $enrollment->forceFill(['roll_no' => null])->saveQuietly();
                }
            }

            $changed = 0;
            foreach ($students->values() as $i => $enrollment) {
                if ($this->change->renumber($enrollment, $old[$enrollment->id], $i + 1, $userId, $reason)) {
                    $changed++;
                }
            }

            return $changed;
        });
    }

    /**
     * Gives a house to each enrolled student of the section who has none: the house with the
     * fewest of the student's gender in the section, then the fewest in the year, then by name.
     * Answers how many students were given one.
     */
    public function fillHouses(Section $section, int $userId): int
    {
        $this->assertOpen($section);
        $houses = House::query()->whereNull('archived_at')->get()->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
        if ($houses->isEmpty()) {
            throw ValidationException::withMessages(['section' => __('students.enrollment.no_houses')]);
        }
        $reason = __('students.enrollment.houses_reason');

        return DB::transaction(function () use ($section, $houses, $userId, $reason) {
            $students = $this->ordered($this->students($section), RollRule::Name);
            $inSection = [];
            foreach ($students as $e) {
                if ($e->house_id !== null) {
                    $inSection[$e->house_id][$e->student->gender->value] = ($inSection[$e->house_id][$e->student->gender->value] ?? 0) + 1;
                }
            }
            $inYear = StudentEnrollment::query()->where('academic_year_id', $section->academic_year_id)->where('status', EnrollmentStatus::Enrolled->value)
                ->whereNotNull('house_id')->get(['house_id'])->countBy('house_id')->all();

            $given = 0;
            foreach ($students->filter(fn (StudentEnrollment $e) => $e->house_id === null) as $enrollment) {
                $gender = $enrollment->student->gender->value;
                $house = $houses->reduce(function (?House $best, House $h) use ($inSection, $inYear, $gender) {
                    $rank = fn (House $x) => [$inSection[$x->id][$gender] ?? 0, $inYear[$x->id] ?? 0];

                    return $best === null || $rank($h) < $rank($best) ? $h : $best;
                });
                if ($house === null) {
                    continue;
                }
                $this->change->setHouse($enrollment, $house, $userId, $reason);
                $inSection[$house->id][$gender] = ($inSection[$house->id][$gender] ?? 0) + 1;
                $inYear[$house->id] = ($inYear[$house->id] ?? 0) + 1;
                $given++;
            }

            return $given;
        });
    }

    /**
     * Sets the choices of many students of the section at once.
     *
     * @param  array<string, array<string, ?string>>  $choices  by enrollment public ID: subject public ID (or null) by group key
     */
    public function saveChoices(Section $section, array $choices, int $userId): void
    {
        $this->assertOpen($section);
        $students = $this->students($section)->keyBy('ulid');
        DB::transaction(function () use ($students, $choices, $userId) {
            foreach ($choices as $enrollmentId => $groups) {
                $enrollment = $students->get($enrollmentId)
                    ?? throw ValidationException::withMessages(['choices' => __('students.enrollment.not_in_section')]);
                try {
                    $this->change->setChoices($enrollment, $groups, $userId);
                } catch (ValidationException $e) {
                    // Say whose choice was wrong.
                    throw ValidationException::withMessages(["choices.{$enrollmentId}" => "{$enrollment->student->full_name}: ".collect($e->errors())->flatten()->first()]);
                }
            }
        });
    }

    /**
     * @param  Collection<int, StudentEnrollment>  $students
     * @return Collection<int, StudentEnrollment>
     */
    public function ordered(Collection $students, RollRule $rule): Collection
    {
        $name = fn (StudentEnrollment $e) => mb_strtolower($e->student->full_name);
        $girlsFirst = fn (StudentEnrollment $e) => match ($e->student->gender) {
            Gender::Female => 0, Gender::Male => 1, default => 2,
        };
        $boysFirst = fn (StudentEnrollment $e) => match ($e->student->gender) {
            Gender::Male => 0, Gender::Female => 1, default => 2,
        };

        return $students->sort(fn (StudentEnrollment $a, StudentEnrollment $b) => match ($rule) {
            RollRule::Name => strnatcmp($name($a), $name($b)),
            RollRule::GirlsFirst => [$girlsFirst($a), $name($a)] <=> [$girlsFirst($b), $name($b)],
            RollRule::BoysFirst => [$boysFirst($a), $name($a)] <=> [$boysFirst($b), $name($b)],
            RollRule::AdmissionNo => strnatcasecmp($a->student->admission_no, $b->student->admission_no),
        } ?: $a->id <=> $b->id)->values();
    }

    private function assertOpen(Section $section): void
    {
        $section->loadMissing('academicYear');
        if ($section->academicYear->isClosed()) {
            throw ValidationException::withMessages(['section' => __('students.enrollment.year_closed', ['year' => $section->academicYear->name])]);
        }
    }
}
