<?php

namespace App\Modules\Students\Support;

use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\House;
use App\Modules\Students\Enums\EnrollmentStatus;
use App\Modules\Students\Models\BatchStudent;
use App\Modules\Students\Models\StudentEnrollment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * One academic year's students, filtered as the Students list and its export ask (decision 97).
 * Class and section always come from the year's enrollment.
 *
 * Everyone who sees students finds them by year, class, section, name or admission number. The
 * other filters read the profile (category, disability, what is missing), so they are for those
 * who see the whole profile: a filter is itself a way of reading a field.
 */
final class StudentList
{
    /** Filters that read the profile, and the values each takes. */
    public const DETAIL_FILTERS = ['gender', 'category', 'house', 'only', 'missing'];

    public const ONLY = ['rte', 'cwsn', 'new', 'left'];

    public const MISSING = ['aadhaar', 'apaar', 'pen', 'state_student_id', 'photo', 'blood_group'];

    /**
     * @param  array<string, mixed>  $filters  year (resolved by the caller), class, section, search and the detail filters
     * @return Builder<StudentEnrollment>
     */
    public static function query(AcademicYear $year, array $filters, bool $wholeProfile, ?TaughtStudents $taught = null): Builder
    {
        $given = array_filter(array_intersect_key($filters, array_flip(self::DETAIL_FILTERS)), fn ($v) => $v !== null && $v !== '');
        if (! $wholeProfile && $given !== []) {
            abort(403);
        }
        self::check($given);

        $search = trim((string) ($filters['search'] ?? ''));
        $taughtSections = $taught === null ? [] : $taught->sections;
        $taughtBatches = $taught === null ? [] : $taught->batches;
        $only = $given['only'] ?? null;
        $missing = $given['missing'] ?? null;

        return StudentEnrollment::query()
            ->join('students', 'students.id', '=', 'student_enrollments.student_id')
            ->join('sections', 'sections.id', '=', 'student_enrollments.section_id')
            ->join('school_classes', 'school_classes.id', '=', 'student_enrollments.school_class_id')
            ->where('student_enrollments.academic_year_id', $year->id)
            // A teacher's own students (decision 103): their sections and their batches' members.
            ->when($taught !== null, fn ($q) => $q->where('student_enrollments.status', EnrollmentStatus::Enrolled->value)->where(fn ($q) => $q->whereIn('student_enrollments.section_id', $taughtSections)
                ->orWhereIn('student_enrollments.id', BatchStudent::query()->whereIn('batch_id', $taughtBatches)->select('student_enrollment_id'))))
            ->when(($filters['class'] ?? '') !== '', fn ($q) => $q->where('school_classes.ulid', (string) $filters['class']))
            ->when(($filters['section'] ?? '') !== '', fn ($q) => $q->where('sections.ulid', (string) $filters['section']))
            ->when($search !== '', function ($q) use ($search, $wholeProfile) {
                $escaped = addcslashes($search, '%_\\');
                $digits = preg_replace('/[\s\-]/', '', $search) ?? $search;
                $q->where(function ($q) use ($escaped, $digits, $wholeProfile) {
                    $q->whereLike('students.full_name', "%{$escaped}%")
                        ->orWhereLike('students.name_local', "%{$escaped}%")
                        ->orWhereLike('students.admission_no', $escaped);
                    // The national and state IDs, typed whole, find the student too.
                    if ($wholeProfile) {
                        $q->orWhere('students.apaar_id', $digits)->orWhere('students.pen', $digits)
                            ->orWhereLike('students.state_student_id', $escaped);
                    }
                });
            })
            ->when(isset($given['gender']), fn ($q) => $q->where('students.gender', $given['gender']))
            ->when(isset($given['category']), fn ($q) => $q->where('students.category', $given['category']))
            ->when(isset($given['house']), fn ($q) => $q->whereIn('student_enrollments.house_id', House::query()->where('ulid', $given['house'])->select('id')))
            // Those who left during the year (decision 106) only when asked for; otherwise those who stayed.
            ->when($only === 'left', fn ($q) => $q->whereIn('student_enrollments.status', [EnrollmentStatus::Withdrawn->value, EnrollmentStatus::TransferredOut->value]),
                fn ($q) => $q->whereNotIn('student_enrollments.status', [EnrollmentStatus::Withdrawn->value, EnrollmentStatus::TransferredOut->value]))
            ->when($only === 'rte', fn ($q) => $q->where('students.is_rte', true))
            ->when($only === 'cwsn', fn ($q) => $q->whereNotNull('students.cwsn_type'))
            ->when($only === 'new', fn ($q) => $q->whereBetween('students.admission_date', [$year->starts_on->toDateString(), $year->ends_on->toDateString()]))
            ->when($missing !== null, fn ($q) => $q->whereNull(match ($missing) {
                'aadhaar' => 'students.aadhaar_last4',
                'apaar' => 'students.apaar_id',
                'pen' => 'students.pen',
                'state_student_id' => 'students.state_student_id',
                'photo' => 'students.photo_file_id',
                default => 'students.blood_group',
            }))
            ->select('student_enrollments.*')
            ->orderBy('school_classes.level')->orderBy('sections.name')
            // In one section, by roll number (PostgreSQL puts those without one last), then name.
            ->when(($filters['section'] ?? '') !== '', fn ($q) => $q->orderBy('student_enrollments.roll_no'))
            ->orderBy('students.full_name');
    }

    /** @param  array<string, mixed>  $given */
    private static function check(array $given): void
    {
        $allowed = [
            'gender' => ['male', 'female', 'transgender'],
            'category' => ['general', 'obc', 'sc', 'st', 'ews'],
            'only' => self::ONLY,
            'missing' => self::MISSING,
        ];
        foreach ($allowed as $key => $values) {
            if (isset($given[$key]) && ! in_array($given[$key], $values, true)) {
                throw ValidationException::withMessages([$key => __('students.list.filter_unknown')]);
            }
        }
        if (isset($given['house']) && (! is_string($given['house']) || preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/i', $given['house']) !== 1)) {
            throw ValidationException::withMessages(['house' => __('students.list.filter_unknown')]);
        }
    }
}
