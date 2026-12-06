<?php

namespace App\Modules\Students\Enrollment;

use App\Modules\SchoolSetup\Models\ClassSubject;
use App\Modules\SchoolSetup\Models\Subject;
use App\Modules\Students\Models\StudentEnrollment;
use Illuminate\Support\Collection;

/**
 * What a class takes in a year, for one stream (decision 87), split as a student sees it
 * (decision 92): the subjects everyone takes, and the choice groups, one subject of each.
 */
final class SubjectScheme
{
    /**
     * @param  list<Subject>  $common  in the report card's order
     * @param  array<string, array{name: string, subjects: list<Subject>}>  $groups  by group key
     */
    private function __construct(public readonly array $common, public readonly array $groups) {}

    public static function of(int $yearId, int $classId, ?int $streamId): self
    {
        /** @var Collection<int, ClassSubject> $rows */
        $rows = ClassSubject::query()->with('subject')
            ->where('academic_year_id', $yearId)->where('school_class_id', $classId)->whereNull('archived_at')
            ->where(fn ($q) => $q->whereNull('stream_id')->when($streamId !== null, fn ($q) => $q->orWhere('stream_id', $streamId)))
            ->get()
            // The class's own list first, then the stream's, each in its order.
            ->sortBy([fn (ClassSubject $a, ClassSubject $b) => [$a->stream_id !== null, $a->sort_order] <=> [$b->stream_id !== null, $b->sort_order]]);

        $common = [];
        $groups = [];
        foreach ($rows as $row) {
            if ($row->elective_group === null) {
                $common[] = $row->subject;

                continue;
            }
            $key = self::key($row->elective_group);
            $groups[$key] ??= ['name' => $row->elective_group, 'subjects' => []];
            $groups[$key]['subjects'][] = $row->subject;
        }

        return new self($common, $groups);
    }

    public static function forEnrollment(StudentEnrollment $enrollment): self
    {
        return self::of($enrollment->academic_year_id, $enrollment->school_class_id, $enrollment->stream_id);
    }

    /** A group's key: its name in lower case, so "Second language" and "second language" are one. */
    public static function key(string $group): string
    {
        return mb_strtolower(trim($group));
    }

    /** Whether the subject is one of the group's. */
    public function offers(string $groupKey, int $subjectId): bool
    {
        foreach ($this->groups[$groupKey]['subjects'] ?? [] as $subject) {
            if ($subject->id === $subjectId) {
                return true;
            }
        }

        return false;
    }

    /**
     * The subject IDs a student with these choices takes.
     *
     * @param  array<string, int>  $choices  subject ID by group key
     * @return list<int>
     */
    public function takenWith(array $choices): array
    {
        $ids = array_map(fn (Subject $s) => $s->id, $this->common);
        foreach ($choices as $key => $subjectId) {
            if ($this->offers($key, $subjectId)) {
                $ids[] = $subjectId;
            }
        }

        return array_values(array_unique($ids));
    }
}
