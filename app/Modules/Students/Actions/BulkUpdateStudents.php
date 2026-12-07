<?php

namespace App\Modules\Students\Actions;

use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\House;
use App\Modules\Students\Enums\Religion;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentEnrollment;
use App\Platform\CustomFields\CustomFields;
use App\Platform\CustomFields\Enums\FieldType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * One field set to one value for several students of a year at once (decision 98). Each student
 * is changed as if by hand: audited one by one, a house change written to the year's history.
 * All or nothing. Name, date of birth and category are not offered: they need approval.
 */
final class BulkUpdateStudents
{
    public const MAX = 100;

    /** Fields of the profile that may be set for many students at once. */
    public const PROFILE_FIELDS = ['mother_tongue', 'nationality', 'religion', 'is_rte', 'is_minority', 'is_bpl'];

    public function __construct(private readonly ChangeEnrollment $enrollments, private readonly CustomFields $customFields) {}

    /**
     * @param  list<string>  $studentIds  public IDs
     * @return int how many students changed
     */
    public function handle(AcademicYear $year, array $studentIds, string $field, mixed $value, int $userId): int
    {
        $enrollments = StudentEnrollment::query()->with(['student', 'academicYear', 'house'])
            ->where('academic_year_id', $year->id)
            ->whereIn('student_id', Student::query()->whereIn('ulid', $studentIds)->select('id'))->get();
        if ($enrollments->count() !== count(array_unique($studentIds))) {
            throw ValidationException::withMessages(['students' => __('students.bulk.students_unknown')]);
        }

        $apply = $this->change($field, $value, $year, $userId);

        return DB::transaction(function () use ($enrollments, $apply) {
            $changed = 0;
            foreach ($enrollments as $enrollment) {
                $changed += $apply($enrollment) ? 1 : 0;
            }

            return $changed;
        });
    }

    /**
     * What to do to each enrollment, after checking the value once.
     *
     * @return callable(StudentEnrollment): bool whether it changed
     */
    private function change(string $field, mixed $value, AcademicYear $year, int $userId): callable
    {
        if ($field === 'house') {
            if ($year->isClosed()) {
                throw ValidationException::withMessages(['field' => __('students.enrollment.year_closed', ['year' => $year->name])]);
            }
            $house = $value === null ? null : (House::query()->whereNull('archived_at')->where('ulid', (string) $value)->first()
                ?? throw ValidationException::withMessages(['value' => __('students.enrollment.house_unknown')]));

            return function (StudentEnrollment $e) use ($house, $userId) {
                $was = $e->house_id;
                $this->enrollments->setHouse($e, $house, $userId, __('students.bulk.reason'));

                return $was !== $house?->id;
            };
        }

        if (in_array($field, self::PROFILE_FIELDS, true)) {
            $value = $this->profileValue($field, $value);

            return function (StudentEnrollment $e) use ($field, $value) {
                $student = $e->student;
                $student->setAttribute($field, $value);
                $dirty = $student->isDirty($field);
                $student->save();

                return $dirty;
            };
        }

        if (str_starts_with($field, 'custom:')) {
            $key = substr($field, 7);
            $definition = $this->customFields->definitions('student')->firstWhere('key', $key);
            if ($definition === null || $definition->type === FieldType::File || ($definition->is_sensitive && ! $this->customFields->maySeeSensitive('student'))) {
                throw ValidationException::withMessages(['field' => __('students.bulk.field_unknown')]);
            }

            return function (StudentEnrollment $e) use ($key, $value) {
                $student = $e->student;
                $before = $student->getAttributes()['custom_fields'] ?? null;
                $student->fillCustomFields([$key => $value])->save();

                return ($student->getAttributes()['custom_fields'] ?? null) !== $before;
            };
        }

        throw ValidationException::withMessages(['field' => __('students.bulk.field_unknown')]);
    }

    private function profileValue(string $field, mixed $value): mixed
    {
        $rules = match ($field) {
            'mother_tongue' => ['nullable', 'string', 'max:40'],
            'nationality' => ['required', 'string', 'max:40'],
            'religion' => ['nullable', Rule::enum(Religion::class)],
            default => ['required', 'boolean'],
        };
        $value = is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;
        validator(['value' => $value], ['value' => $rules])->validate();

        return str_starts_with($field, 'is_') ? filter_var($value, FILTER_VALIDATE_BOOL) : $value;
    }
}
