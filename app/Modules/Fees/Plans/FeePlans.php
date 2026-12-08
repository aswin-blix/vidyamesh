<?php

namespace App\Modules\Fees\Plans;

use App\Modules\Fees\Demands\Demands;
use App\Modules\Fees\Enums\FeeStructureStatus;
use App\Modules\Fees\Enums\PlanBasis;
use App\Modules\Fees\Models\FeeStructure;
use App\Modules\Fees\Models\StudentFeePlan;
use App\Modules\Fees\Structures\Applicability;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\Students\Enums\EnrollmentEventKind;
use App\Modules\Students\Models\EnrollmentEvent;
use App\Modules\Students\Models\StudentEnrollment;
use App\Modules\Students\Models\StudentStatusChange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as Rows;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Keeps each student's fee plans in step with the approved fee structures (decision 113). The
 * only writer of `student_fee_plans`. It is run for a whole year when a structure is approved,
 * archived or brought back, for one student when their year changes (`EnrollmentChanged`), and
 * every night for every school, so a change made while Fees was off is caught up. Running it
 * again changes nothing.
 *
 * A plan that no longer applies is ended, never changed: on the day the student left; the day
 * before a revision that replaces it was approved; or the day before the change that moved the
 * student (a section or stream change, a re-admission), else the day before today. A plan that
 * newly applies takes over from the one it replaces (forward only) or, when nothing came before,
 * starts on the student's first day. A plan ended before it began charges nothing, and the one
 * after it takes its place from the start, as when an admission is corrected on the first day.
 * The students' demands are then brought in step with their plans (`Demands`, decision 116).
 */
final class FeePlans
{
    public function __construct(private readonly Demands $demands) {}

    /** @param  list<int>|null  $only  enrollment IDs; all of the year's when null */
    public function syncYear(AcademicYear $year, ?array $only = null): void
    {
        if ($year->isClosed()) {
            return;
        }

        $structures = FeeStructure::query()->where('academic_year_id', $year->id)
            ->where('status', FeeStructureStatus::Approved->value)->get()->keyBy('id');
        $active = $structures->whereNull('archived_at');
        $facts = EnrollmentFacts::load($year, $only);

        $plans = StudentFeePlan::query()
            ->when($only !== null, fn ($q) => $q->whereIn('student_enrollment_id', $only))
            ->whereIn('fee_structure_id', $structures->keys())->orderBy('id')->get()->groupBy('student_enrollment_id');

        $ids = collect($only ?? [])->merge($facts->keys())->merge($plans->keys())->map(fn ($id) => (int) $id)->unique()->values();
        if ($ids->isEmpty()) {
            return;
        }

        $changes = $this->changeDates(array_values($ids->all()), $facts);
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();

        DB::transaction(function () use ($ids, $facts, $plans, $structures, $active, $changes, $today, $year) {
            foreach ($ids as $id) {
                $this->syncOne($id, $facts->get($id), $plans->get($id, new Rows), $structures, $active, $changes, $today, $year);
            }
        });
        $this->demands->syncYear($year, $only === null ? null : array_values($ids->all()));
    }

    /** One student's year, as when it changed. */
    public function syncEnrollment(int $enrollmentId): void
    {
        $yearId = StudentEnrollment::query()->whereKey($enrollmentId)->value('academic_year_id')
            ?? StudentFeePlan::query()->where('student_enrollment_id', $enrollmentId)->with('structure')->first()?->structure->academic_year_id;
        $year = $yearId === null ? null : AcademicYear::query()->find((int) $yearId);
        if ($year !== null) {
            $this->syncYear($year, [$enrollmentId]);
        }
    }

    /** Every year that is not closed. */
    public function syncOpenYears(): void
    {
        foreach (AcademicYear::query()->orderBy('starts_on')->get() as $year) {
            $this->syncYear($year);
        }
    }

    /**
     * @param  Rows<int, StudentFeePlan>  $plans
     * @param  Collection<int, FeeStructure>  $structures  the year's approved structures, archived too
     * @param  Collection<int, FeeStructure>  $active
     * @param  array{events: Collection<array-key, Rows<int, EnrollmentEvent>>, statuses: Collection<array-key, Rows<int, StudentStatusChange>>}  $changes
     */
    private function syncOne(int $id, ?EnrollmentFacts $facts, Collection $plans, Collection $structures, Collection $active, array $changes, CarbonImmutable $today, AcademicYear $year): void
    {
        $desired = ($facts === null || $facts->hasLeft()) ? collect()
            : $active->filter(fn (FeeStructure $s) => Applicability::fromStored($s->applies_to)->admits($facts));

        /** @var Collection<int, StudentFeePlan> $open */
        $open = $plans->whereNull('ends_on')->keyBy('fee_structure_id');
        /** @var array<int, StudentFeePlan> $ended  ended now, by structure */
        $ended = [];

        foreach ($open as $structureId => $plan) {
            if ($desired->has($structureId)) {
                continue;
            }
            $successor = $desired->first(fn (FeeStructure $s) => in_array($structureId, $this->replaced($s, $structures), true));
            $last = match (true) {
                $facts === null => $plan->starts_on->subDay(),
                $facts->hasLeft() => $facts->leftOn ?? $today,
                $successor !== null && $successor->approved_at !== null => $successor->approved_at->setTimezone('Asia/Kolkata')->startOfDay()->toImmutable()->subDay(),
                default => $this->changeDate($facts, $plan, $changes, $today, $year)->subDay(),
            };
            $plan->forceFill(['ends_on' => $last->max($plan->starts_on->subDay())->toDateString()])->save();
            $ended[$structureId] = $plan;
        }

        if ($facts === null) {
            return;
        }

        foreach ($desired as $structure) {
            if ($open->has($structure->id)) {
                continue;
            }
            $chain = $this->replaced($structure, $structures);
            $before = collect($ended)->first(fn (StudentFeePlan $p, int $sid) => in_array($sid, $chain, true)) ?? collect($ended)->first();
            $earlier = $plans->first(fn (StudentFeePlan $p) => $p->ends_on !== null && ! isset($ended[$p->fee_structure_id])
                && in_array($p->fee_structure_id, [$structure->id, ...$chain], true));

            [$basis, $from] = match (true) {
                $before !== null && $before->isVoid() => [$before->basis, $before->starts_on],
                $before !== null => [PlanBasis::Moved, $before->ends_on?->addDay() ?? $today],
                // It applied before, as before a re-admission or an archived structure brought back.
                $earlier !== null => [PlanBasis::Moved, $this->changeDate($facts, $earlier, $changes, $today, $year)],
                default => [PlanBasis::Joined, $facts->joinedOn],
            };

            StudentFeePlan::query()->create([
                'student_enrollment_id' => $id, 'fee_structure_id' => $structure->id,
                'basis' => $basis, 'starts_on' => $from->max($facts->joinedOn)->toDateString(),
            ]);
        }
    }

    /**
     * The structures this one replaces, its revision's predecessors in turn.
     *
     * @param  Collection<int, FeeStructure>  $structures
     * @return list<int>
     */
    private function replaced(FeeStructure $structure, Collection $structures): array
    {
        $chain = [];
        $at = $structure->replaces_id;
        while ($at !== null && ! in_array($at, $chain, true)) {
            $chain[] = $at;
            $at = $structures->get($at)?->replaces_id;
        }

        return $chain;
    }

    /**
     * The day the student's year last changed since the plan was made (or last ended): a section or stream
     * change, or coming back after leaving. Today when nothing was recorded; never before the
     * student joined or after the year.
     *
     * @param  array{events: Collection<array-key, Rows<int, EnrollmentEvent>>, statuses: Collection<array-key, Rows<int, StudentStatusChange>>}  $changes
     */
    private function changeDate(EnrollmentFacts $facts, StudentFeePlan $plan, array $changes, CarbonImmutable $today, AcademicYear $year): CarbonImmutable
    {
        $since = $plan->updated_at;
        $dates = $changes['events']->get($facts->enrollmentId, new Rows)->filter(fn (EnrollmentEvent $e) => $e->created_at->gte($since))->map(fn (EnrollmentEvent $e) => $e->effective_on)
            ->merge($changes['statuses']->get($facts->studentId, new Rows)->filter(fn (StudentStatusChange $c) => $c->created_at->gte($since))->map(fn (StudentStatusChange $c) => $c->effective_on));
        $day = $today;
        if ($dates->isNotEmpty()) {
            $day = $dates->sortBy(fn (CarbonImmutable $d) => $d->toDateString())->last() ?? $today;
        }

        return $day->max($facts->joinedOn)->min($year->ends_on);
    }

    /**
     * Section and stream changes of these enrollments, and their students' leaving and coming back.
     *
     * @param  list<int>  $ids
     * @param  Collection<int, EnrollmentFacts>  $facts
     * @return array{events: Collection<array-key, Rows<int, EnrollmentEvent>>, statuses: Collection<array-key, Rows<int, StudentStatusChange>>}
     */
    private function changeDates(array $ids, Collection $facts): array
    {
        return [
            'events' => EnrollmentEvent::query()->whereIn('student_enrollment_id', $ids)
                ->whereIn('kind', [EnrollmentEventKind::SectionChange->value, EnrollmentEventKind::StreamChange->value])->get()->groupBy('student_enrollment_id'),
            'statuses' => StudentStatusChange::query()->whereIn('student_id', $facts->map(fn (EnrollmentFacts $f) => $f->studentId)->values())->get()->groupBy('student_id'),
        ];
    }
}
