<?php

namespace App\Modules\Students\Actions;

use App\Modules\SchoolSetup\Models\Section;
use App\Modules\Students\Enums\EnrollmentStatus;
use App\Modules\Students\Enums\Gender;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentCorrection;
use App\Modules\Students\Models\StudentEnrollment;
use App\Modules\Students\StudentsServiceProvider;
use App\Platform\Files\FileStorage;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Modules\Modules;
use App\Platform\Sequences\Sequences;
use App\Platform\Tenancy\Models\State;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PDOException;

/**
 * Admits a student into a section of an academic year, and changes a student's details
 * (decision 90); a change of name, date of birth or category goes to the Principal (decision 98). Admitting takes the next admission number unless one is typed, and creates the
 * student and the year's enrollment together. The model's audit records both.
 */
final class SaveStudent
{
    /** How many numbers of the series may already be taken by hand before giving up. */
    private const MAX_SKIPS = 500;

    public function __construct(
        private readonly Sequences $sequences,
        private readonly FileStorage $files,
        private readonly Modules $modules,
        private readonly RequestCorrection $corrections,
    ) {}

    /** @param  array<string, mixed>  $data  validated by AdmitStudentRequest */
    public function admit(array $data, int $userId): Student
    {
        $section = Section::query()->with(Section::WITH)->where('ulid', (string) $data['section'])->first()
            ?? throw ValidationException::withMessages(['section' => __('students.section_unknown')]);
        $year = $section->academicYear;
        if ($year->isClosed()) {
            throw ValidationException::withMessages(['section' => __('students.year_closed', ['year' => $year->name])]);
        }
        if ($section->isArchived()) {
            throw ValidationException::withMessages(['section' => __('students.section_archived', ['section' => $section->label()])]);
        }
        $admitted = CarbonImmutable::parse((string) $data['admission_date']);
        if ($admitted->greaterThan($year->ends_on)) {
            throw ValidationException::withMessages(['admission_date' => __('students.admitted_after_year', ['year' => $year->name])]);
        }

        $student = new Student($this->attributes($data));
        $this->aadhaar($student, $data);
        $student->admitted_class_id = $section->school_class_id;
        $student->fillCustomFields((array) ($data['custom_fields'] ?? []));
        $photo = $this->newPhoto($data, null, $userId);
        $student->photo_file_id = $photo?->id;

        return $this->guard(fn () => DB::transaction(function () use ($student, $data, $section, $year, $admitted, $photo) {
            $student->admission_no = $this->admissionNumber($data['admission_no'] ?? null);
            $student->save();
            StudentEnrollment::query()->create([
                'student_id' => $student->id,
                'academic_year_id' => $year->id,
                'school_class_id' => $section->school_class_id,
                'section_id' => $section->id,
                'stream_id' => $section->stream_id,
                'status' => EnrollmentStatus::Enrolled,
                // A student admitted before this year (moving their records in) joined it on its first day.
                'joined_on' => $admitted->max($year->starts_on)->toDateString(),
            ]);
            if ($photo !== null) {
                $this->files->attach($photo, $student);
            }

            return $student;
        }));
    }

    /** @param  array<string, mixed>  $data  validated by StudentRequest */
    public function update(Student $student, array $data, int $userId): Student
    {
        $student->fill($this->attributes($data));
        $corrections = $this->heldForApproval($student);
        $this->aadhaar($student, $data);
        if (isset($data['admission_no'])) {
            $student->admission_no = (string) $data['admission_no'];
            if ($student->isDirty('admission_no')) {
                $this->assertNumberFree($student->admission_no, $student->id);
            }
        }
        $student->fillCustomFields((array) ($data['custom_fields'] ?? []));
        $current = $student->photo_file_id === null ? null : StoredFile::query()->find($student->photo_file_id);
        $photo = $this->newPhoto($data, $current, $userId);
        if (($data['photo'] ?? null) === null) {
            $student->photo_file_id = null;
        } elseif ($photo !== null) {
            $student->photo_file_id = $photo->id;
        }

        return $this->guard(fn () => DB::transaction(function () use ($student, $photo, $corrections, $data, $userId) {
            $student->save();
            if ($photo !== null) {
                $this->files->attach($photo, $student);
            }
            if ($corrections !== []) {
                $this->corrections->handle($student, $corrections, $data['correction_reason'] ?? null, $userId);
            }

            return $student;
        }));
    }

    /**
     * Name, date of birth and category are corrected only with the Principal's approval (decision
     * 98): the values asked for are taken out of this change and returned, to be requested.
     *
     * @return array<string, ?string>
     */
    private function heldForApproval(Student $student): array
    {
        $wanted = [];
        foreach (StudentCorrection::FIELDS as $field) {
            if ($student->isDirty($field)) {
                $wanted[$field] = StudentCorrection::value($student, $field);
                $student->setAttribute($field, $student->getOriginal($field));
            }
        }

        return $wanted;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $girl = $data['gender'] === Gender::Female->value;
        if (! empty($data['is_single_girl_child']) && ! $girl) {
            throw ValidationException::withMessages(['is_single_girl_child' => __('students.single_girl_child')]);
        }

        return [
            'admission_date' => $data['admission_date'],
            'full_name' => $data['full_name'],
            'name_local' => $data['name_local'] ?? null,
            'date_of_birth' => $data['date_of_birth'],
            'gender' => $data['gender'],
            'blood_group' => $data['blood_group'] ?? null,
            'category' => $data['category'] ?? null,
            'religion' => $data['religion'] ?? null,
            'community' => $data['community'] ?? null,
            'mother_tongue' => $data['mother_tongue'] ?? null,
            'nationality' => $data['nationality'] ?? 'Indian',
            'aadhaar_last4' => $data['aadhaar_last4'] ?? null,
            'apaar_id' => $data['apaar_id'] ?? null,
            'pen' => $data['pen'] ?? null,
            'state_student_id' => $data['state_student_id'] ?? null,
            'is_rte' => (bool) ($data['is_rte'] ?? false),
            'cwsn_type' => $data['cwsn_type'] ?? null,
            'is_minority' => (bool) ($data['is_minority'] ?? false),
            'is_bpl' => (bool) ($data['is_bpl'] ?? false),
            'is_single_girl_child' => $girl && (bool) ($data['is_single_girl_child'] ?? false),
            'address' => $this->address($data['address'] ?? null),
            'previous_school' => $this->filled($data['previous_school'] ?? null),
        ];
    }

    /**
     * @param  ?array<string, ?string>  $address
     * @return ?array<string, ?string>
     */
    private function address(?array $address): ?array
    {
        $address = $this->filled($address);
        if (isset($address['state']) && ! State::query()->where('gst_code', $address['state'])->exists()) {
            throw ValidationException::withMessages(['address.state' => __('students.state_unknown')]);
        }

        return $address;
    }

    /**
     * @param  ?array<string, ?string>  $values
     * @return ?array<string, ?string>
     */
    private function filled(?array $values): ?array
    {
        $values = array_filter($values ?? [], fn ($v) => $v !== null && $v !== '');
        // In the order PostgreSQL keeps jsonb keys, so an unchanged value is not seen as changed.
        uksort($values, fn (string $a, string $b) => [strlen($a), $a] <=> [strlen($b), $b]);

        return $values === [] ? null : $values;
    }

    /**
     * The full Aadhaar number, where the school keeps it (decision 96). Typed whole, it is kept
     * with its last four digits. Otherwise the last four digits are as typed, and a full number
     * kept before stays only while they still match it: changing or clearing them forgets it.
     *
     * @param  array<string, mixed>  $data
     */
    private function aadhaar(Student $student, array $data): void
    {
        $full = $data['aadhaar'] ?? null;
        if ($full !== null) {
            if (! $this->modules->enabled(StudentsServiceProvider::FULL_AADHAAR)) {
                throw ValidationException::withMessages(['aadhaar' => __('students.aadhaar.not_kept')]);
            }
            $student->keepFullAadhaar((string) $full);

            return;
        }
        if ($student->aadhaar_no_hash !== null && $student->isDirty('aadhaar_last4')) {
            $student->forgetFullAadhaar();
        }
    }

    /** A typed number, or the series' next one that nobody has, taken inside the transaction. */
    private function admissionNumber(?string $typed): string
    {
        if ($typed !== null) {
            $this->assertNumberFree($typed, null);

            return $typed;
        }
        for ($i = 0; $i <= self::MAX_SKIPS; $i++) {
            $number = $this->sequences->next(StudentsServiceProvider::ADMISSION_SERIES);
            if (! $this->numberTaken($number, null)) {
                return $number;
            }
        }

        throw ValidationException::withMessages(['admission_no' => __('students.admission_no_full')]);
    }

    private function assertNumberFree(string $number, ?int $except): void
    {
        if ($this->numberTaken($number, $except)) {
            throw ValidationException::withMessages(['admission_no' => __('students.admission_no_taken', ['number' => $number])]);
        }
    }

    private function numberTaken(string $number, ?int $except): bool
    {
        return Student::query()->whereLike('admission_no', addcslashes($number, '%_\\'))
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except))->exists();
    }

    /**
     * A photo the form sent that the student does not have yet: one this person uploaded as a
     * student photo, confirmed and not used elsewhere. Null when nothing new was sent.
     *
     * @param  array<string, mixed>  $data
     */
    private function newPhoto(array $data, ?StoredFile $current, int $userId): ?StoredFile
    {
        $id = $data['photo'] ?? null;
        if ($id === null || $id === $current?->ulid) {
            return null;
        }
        $file = StoredFile::query()->where('ulid', (string) $id)->first();
        if ($file === null || $file->category !== StudentsServiceProvider::PHOTO_FILES || ! $file->isUploaded()
            || $file->uploaded_by !== $userId || $file->owner_type !== null) {
            throw ValidationException::withMessages(['photo' => __('students.photo_invalid')]);
        }

        return $file;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $save
     * @return T
     */
    private function guard(callable $save): mixed
    {
        try {
            return $save();
        } catch (PDOException $e) {
            foreach (['students_admission_no_unique' => 'admission_no', 'students_apaar_unique' => 'apaar_id', 'students_pen_unique' => 'pen', 'students_aadhaar_unique' => 'aadhaar'] as $index => $field) {
                if (str_contains($e->getMessage(), $index)) {
                    throw ValidationException::withMessages([$field => __("students.taken.{$field}")]);
                }
            }
            throw $e;
        }
    }
}
