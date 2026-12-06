<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Enums\ClassStage;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\ClassSubject;
use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\SchoolSetup\Models\Stream;
use App\Modules\SchoolSetup\Models\Subject;
use App\Modules\SchoolSetup\Structure\CbsePlan;
use App\Modules\SchoolSetup\Structure\SubjectList;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Fills in a year's subjects of each class from the ready-made CBSE plan (decision 93). A class
 * (or stream) that already has a list this year is left as it is, as copying from another year
 * leaves it. A subject the school does not have, by name, is added first, as the subjects list adds it.
 */
final class ApplyCbsePlan
{
    public function __construct(private readonly SaveClassSubjects $lists, private readonly SaveStructureItem $save) {}

    /** @return array{lists: int, skipped: int, subjects: int} lists filled, lists left as they were, subjects added */
    public function handle(AcademicYear $year): array
    {
        if ($year->isClosed()) {
            throw ValidationException::withMessages(['year' => __('school_setup.subjects.plan_year_closed', ['year' => $year->name])]);
        }
        $classes = SchoolClass::query()->active()->orderBy('level')->get();
        if ($classes->isEmpty()) {
            throw ValidationException::withMessages(['year' => __('school_setup.subjects.plan_no_classes')]);
        }
        $streams = Stream::query()->active()->get()->filter(fn (Stream $s) => in_array(mb_strtolower($s->name), CbsePlan::STREAMS, true));
        $taken = ClassSubject::query()->active()->where('academic_year_id', $year->id)->get()
            ->map(fn (ClassSubject $r) => "{$r->school_class_id}-{$r->stream_id}")->unique()->all();

        return DB::transaction(function () use ($year, $classes, $streams, $taken) {
            $counts = ['lists' => 0, 'skipped' => 0, 'subjects' => 0];
            foreach ($classes as $class) {
                $lists = [[null, CbsePlan::forLevel($class->level)]];
                if ($class->stage === ClassStage::SeniorSecondary) {
                    foreach ($streams as $stream) {
                        $lists[] = [$stream, CbsePlan::forStream($stream->name)];
                    }
                }
                foreach ($lists as [$stream, $plan]) {
                    if (in_array("{$class->id}-{$stream?->id}", $taken, true)) {
                        $counts['skipped']++;

                        continue;
                    }
                    $subjects = [];
                    foreach ($plan as [$name, $group]) {
                        $subjects[] = ['subject_id' => $this->subject($name, $counts)->ulid, 'elective_group' => $group];
                    }
                    $this->lists->handle($year, ['school_class_id' => $class->ulid, 'stream_id' => $stream?->ulid, 'subjects' => $subjects]);
                    $counts['lists']++;
                }
            }

            return $counts;
        });
    }

    /** @param  array{lists: int, skipped: int, subjects: int}  $counts */
    private function subject(string $name, array &$counts): Subject
    {
        $found = Subject::query()->active()->whereLike('name', addcslashes($name, '%_\\'))->first();
        if ($found !== null) {
            return $found;
        }
        $fields = CbsePlan::subject($name) ?? throw new LogicException("The CBSE plan names a subject with no definition: {$name}.");
        $list = new SubjectList;
        try {
            $subject = $this->save->handle($list, null, $fields);
        } catch (ValidationException) {
            // Its short code belongs to another of the school's subjects: add it without one.
            $subject = $this->save->handle($list, null, [...$fields, 'code' => null]);
        }
        $subject instanceof Subject || throw new LogicException('Not a Subject.');
        $counts['subjects']++;

        return $subject;
    }
}
