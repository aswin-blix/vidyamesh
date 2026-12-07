<?php

namespace App\Modules\Students\Search;

use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentEnrollment;
use App\Platform\Access\PermissionResolver;
use App\Platform\Search\Contracts\SearchProvider;
use App\Platform\Search\SearchHit;

/**
 * Students for the search box (decision 99): by name, name in the regional language or admission
 * number; for those who see the whole profile also by the exact APAAR ID, PEN or state student ID.
 * An exact admission number first, then names that start with what was typed.
 */
final class StudentSearch implements SearchProvider
{
    /** Matches read before ranking: enough for the best few to be among them. */
    private const CANDIDATES = 40;

    public function __construct(private readonly PermissionResolver $permissions) {}

    public function search(string $term, int $limit): array
    {
        $escaped = addcslashes($term, '%_\\');
        $digits = preg_replace('/[\s\-]/', '', $term) ?? $term;
        $whole = $this->permissions->has('students.profile.view');

        $found = Student::query()
            ->where(function ($q) use ($escaped, $digits, $whole) {
                $q->whereLike('full_name', "%{$escaped}%")
                    ->orWhereLike('name_local', "%{$escaped}%")
                    ->orWhereLike('admission_no', "{$escaped}%");
                if ($whole && preg_match('/^\d{11,12}$/', $digits) === 1) {
                    $q->orWhere('apaar_id', $digits)->orWhere('pen', $digits);
                }
                if ($whole) {
                    $q->orWhereLike('state_student_id', $escaped);
                }
            })
            ->with(['enrollments.academicYear', 'enrollments.section.schoolClass', 'enrollments.section.stream'])
            ->orderBy('full_name')->limit(self::CANDIDATES)->get();

        $lower = mb_strtolower($term);
        $rank = function (Student $s) use ($lower) {
            $name = mb_strtolower($s->full_name);

            return match (true) {
                mb_strtolower($s->admission_no) === $lower => 0,
                str_starts_with($name, $lower) => 1,
                (bool) preg_match('/(^|[\s.])'.preg_quote($lower, '/').'/u', $name) => 2,
                default => 3,
            };
        };

        return array_values($found->sortBy(fn (Student $s) => [$rank($s), mb_strtolower($s->full_name)])->take($limit)->values()
            ->map(function (Student $s) {
                $latest = $s->enrollments->sortByDesc(fn (StudentEnrollment $e) => $e->academicYear->starts_on->toDateString())->first();

                return new SearchHit($s->ulid, $s->full_name, implode(' · ', array_filter([$latest?->placement(), $s->admission_no])), 'student', ['id' => $s->ulid]);
            })->all());
    }
}
