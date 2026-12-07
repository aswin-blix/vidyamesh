<?php

namespace App\Modules\Students\Support;

use App\Modules\Guardians\Contracts\StudentGuardians;
use App\Modules\Students\Enrollment\SubjectScheme;
use App\Modules\Students\Models\EnrollmentSubject;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentEnrollment;
use App\Modules\Students\Models\TransferCertificate;
use App\Platform\Documents\DataField;
use App\Platform\Documents\Rendering\DateInWords;

/**
 * What a transfer certificate prints (decision 107; document 09, Section 5, "Draft"). The
 * records' part (names as in the admission register, date of birth in figures and words,
 * parents, admission, the class left, subjects, state IDs) is kept with the TC when it is asked
 * for, and is the approval's fingerprint; the office's part (dates, reason, conduct, promotion,
 * attendance) is typed on the form. Words are in the TC's language.
 */
final class TransferCertificateData
{
    public function __construct(private readonly StudentGuardians $guardians) {}

    /**
     * The merge fields, for the template editor, with samples.
     *
     * @return list<DataField>
     */
    public static function fields(): array
    {
        $f = fn (string $path, string|int|array|null $sample) => new DataField($path, "students.tc.fields.{$path}", $sample);

        return [
            $f('student.full_name', 'Kavya M'),
            $f('student.name_local', 'காவ்யா மு'),
            $f('student.admission_no', '0412'),
            $f('student.admission_date', '2019-06-03'),
            $f('student.admitted_class', 'Class 1'),
            $f('student.date_of_birth', '2015-03-14'),
            $f('student.date_of_birth_words', 'Fourteenth March Two Thousand Fifteen'),
            $f('student.gender', 'Female'),
            $f('student.father_name', 'R. Murugan'),
            $f('student.mother_name', 'S. Lakshmi'),
            $f('student.guardian_name', null),
            $f('student.nationality', 'Indian'),
            $f('student.religion', 'Hindu'),
            $f('student.category', 'OBC'),
            $f('student.community', 'BC'),
            $f('student.mother_tongue', 'Tamil'),
            $f('student.emis', '3302150412'),
            $f('student.pen', '21345678901'),
            $f('student.apaar_id', '123456789012'),
            $f('tc.last_class', 'Class 6'),
            $f('tc.last_class_level', 6),
            $f('tc.section', 'A'),
            $f('tc.medium', 'English'),
            $f('tc.subjects', ['English', 'Tamil', 'Mathematics', 'Science', 'Social Science']),
            $f('tc.last_attended_on', '2026-11-28'),
            $f('tc.applied_on', '2026-12-01'),
            $f('tc.reason', 'Family moving to Bengaluru'),
            $f('tc.going_to', 'Kendriya Vidyalaya, Hebbal, Bengaluru'),
            $f('tc.conduct', 'Good'),
            $f('tc.promotion', 'Yes'),
            $f('tc.working_days', 112),
            $f('tc.days_present', 106),
            $f('tc.remarks', null),
        ];
    }

    /**
     * The records' part, as they are now, in the TC's language.
     *
     * @return array{student: array<string, mixed>, tc: array<string, mixed>}
     */
    public function records(TransferCertificate $tc): array
    {
        return $this->fromRecords(Student::query()->findOrFail($tc->student_id), StudentEnrollment::query()->findOrFail($tc->student_enrollment_id), $tc->language);
    }

    /** @return array{student: array<string, mixed>, tc: array<string, mixed>} */
    public function fromRecords(Student $student, StudentEnrollment $enrollment, string $language): array
    {
        $word = fn (string $group, ?string $value) => $value === null ? null : __("students.tc.words.{$group}.{$value}", [], $language);
        $parents = $this->guardians->parentNames($student);
        $dob = $student->date_of_birth->toDateString();
        $enrollment->loadMissing(['schoolClass', 'section']);

        return [
            'student' => [
                'full_name' => $student->full_name,
                'name_local' => $student->name_local,
                'admission_no' => $student->admission_no,
                'admission_date' => $student->admission_date->toDateString(),
                'admitted_class' => $student->admittedClass->name,
                'date_of_birth' => $dob,
                // Tamil words wait for a native speaker to check the rules (decision 71): English until then.
                'date_of_birth_words' => DateInWords::say($dob, in_array($language, DateInWords::LANGUAGES, true) ? $language : 'en'),
                'gender' => $word('gender', $student->gender->value),
                'father_name' => $parents['father'],
                'mother_name' => $parents['mother'],
                'guardian_name' => $parents['guardian'],
                'nationality' => $student->nationality,
                'religion' => $word('religion', $student->religion?->value),
                'category' => $word('category', $student->category?->value),
                'community' => $student->community,
                'mother_tongue' => $student->mother_tongue,
                'emis' => $student->state_student_id,
                'pen' => $student->pen,
                'apaar_id' => $student->apaar_id,
            ],
            'tc' => [
                'last_class' => $enrollment->schoolClass->name,
                'last_class_level' => $enrollment->schoolClass->level,
                'section' => $enrollment->section->name,
                'medium' => $word('medium', $enrollment->section->medium),
                'subjects' => $this->subjects($enrollment),
            ],
        ];
    }

    /**
     * Everything the template is given: the records' part kept with the TC, and the office's.
     *
     * @return array{student: array<string, mixed>, tc: array<string, mixed>}
     */
    public function document(TransferCertificate $tc): array
    {
        /** @var array{student: array<string, mixed>, tc: array<string, mixed>} $details */
        $details = $tc->details;
        $details['tc'] = [
            ...$details['tc'],
            'last_attended_on' => $tc->last_attended_on->toDateString(),
            'applied_on' => $tc->applied_on->toDateString(),
            'reason' => $tc->reason,
            'going_to' => $tc->going_to,
            'conduct' => $tc->conduct,
            'promotion' => __("students.tc.words.promotion.{$tc->promotion}", [], $tc->language),
            'working_days' => $tc->working_days,
            'days_present' => $tc->days_present,
            'remarks' => $tc->remarks,
        ];

        return $details;
    }

    /**
     * The subjects of the year left: those everyone in the class takes, and the student's choices.
     *
     * @return list<string>
     */
    private function subjects(StudentEnrollment $enrollment): array
    {
        $scheme = SubjectScheme::forEnrollment($enrollment);
        $names = array_map(fn ($subject) => $subject->name, $scheme->common);
        $chosen = EnrollmentSubject::query()->where('student_enrollment_id', $enrollment->id)->pluck('subject_id', 'group_key');
        foreach ($scheme->groups as $key => $group) {
            foreach ($group['subjects'] as $subject) {
                if (($chosen[$key] ?? null) === $subject->id) {
                    $names[] = $subject->name;
                }
            }
        }

        return $names;
    }
}
