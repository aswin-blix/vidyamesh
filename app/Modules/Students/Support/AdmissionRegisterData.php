<?php

namespace App\Modules\Students\Support;

use App\Modules\Guardians\Contracts\StudentGuardians;
use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Enums\TcStatus;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentEnrollment;
use App\Modules\Students\Models\StudentStatusChange;
use App\Modules\Students\Models\TransferCertificate;
use App\Platform\Audit\AuditTrail;
use App\Platform\Documents\DataField;
use App\Platform\Documents\Rendering\DateInWords;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What the Admission and Withdrawal Register prints (decision 109): one entry per student
 * admitted in the period, by admission number, with the admission as the records give it, every
 * leaving and coming back from the status history, the TCs, and each later change to the
 * admission's details as a dated amendment from the audit log, never only the value as it is now.
 * Words are in the register's language.
 */
final class AdmissionRegisterData
{
    /** The admission's details whose later changes the register prints as amendments. */
    public const AMENDED = [
        'admission_no', 'admission_date', 'admitted_class_id', 'full_name', 'name_local', 'date_of_birth', 'gender',
        'religion', 'category', 'community', 'mother_tongue', 'nationality', 'previous_school',
    ];

    public function __construct(private readonly StudentGuardians $guardians, private readonly AuditTrail $trail) {}

    /**
     * The merge fields, for the template editor, with samples.
     *
     * @return list<DataField>
     */
    public static function fields(): array
    {
        $f = fn (string $path, string|int|array|null $sample) => new DataField($path, "students.registers.fields.{$path}", $sample);

        return [
            $f('register.from', '2026-06-01'),
            $f('register.to', '2027-04-30'),
            $f('register.count', 2),
            $f('entries', [self::sampleEntry(), [
                ...self::sampleEntry(),
                'admission_no' => '0413', 'full_name' => 'Arjun S', 'name_local' => null, 'gender' => 'Male', 'date_of_birth' => '2014-08-02',
                'date_of_birth_words' => 'Second August Two Thousand Fourteen', 'father_name' => 'P. Selvam', 'mother_name' => 'R. Kalaivani', 'admitted_class' => 'Class 6',
                'standing' => 'Transferred', 'left_on' => '2026-11-28', 'left_class' => 'Class 6', 'left_reason' => 'Family moving to Bengaluru',
                'tc_no' => 'TC/0001', 'tc_issued_on' => '2026-12-07',
                'history' => [['on' => '2026-11-28', 'step' => 'Transferred with a TC', 'class' => 'Class 6', 'reason' => 'Family moving to Bengaluru']],
                'amendments' => [], 'cancelled_tcs' => [],
            ]]),
        ];
    }

    /** @return array<string, mixed> */
    private static function sampleEntry(): array
    {
        return [
            'admission_no' => '0412', 'admission_date' => '2026-06-03', 'admitted_class' => 'Class 1', 'full_name' => 'Kavya Murugan', 'name_local' => 'காவ்யா முருகன்',
            'gender' => 'Female', 'date_of_birth' => '2020-03-14', 'date_of_birth_words' => 'Fourteenth March Two Thousand Twenty',
            'father_name' => 'R. Murugan', 'mother_name' => 'S. Lakshmi', 'guardian_name' => null, 'occupation' => 'Teacher',
            'address' => '12, Gandhi Street, T. Nagar, Chennai – 600017', 'nationality' => 'Indian', 'religion' => 'Hindu', 'category' => 'OBC',
            'community' => 'BC', 'mother_tongue' => 'Tamil', 'emis' => '3302150412', 'previous_school' => 'Little Flower Nursery, Chennai', 'previous_tc' => '118, 30/04/2026',
            'standing' => 'Studying', 'left_on' => null, 'left_class' => null, 'left_reason' => null, 'tc_no' => null, 'tc_issued_on' => null,
            'history' => [],
            'amendments' => [['on' => '2026-08-12', 'field' => 'Name', 'from' => 'Kavya M', 'to' => 'Kavya Murugan', 'reason' => 'As in the birth certificate']],
            'cancelled_tcs' => [],
        ];
    }

    /** @return Builder<Student> the students admitted in the period; cancelled admissions are left out by the model */
    public function students(string $from, string $to): Builder
    {
        return Student::query()->whereBetween('admission_date', [$from, $to]);
    }

    /**
     * Everything the template is given.
     *
     * @return array{register: array<string, mixed>, entries: list<array<string, mixed>>}
     */
    public function build(string $from, string $to, string $language): array
    {
        $students = $this->students($from, $to)->with('admittedClass')->get()
            ->sort(fn (Student $a, Student $b) => strnatcasecmp($a->admission_no, $b->admission_no) ?: $a->id <=> $b->id)->values();
        $ids = array_values(array_map('intval', $students->modelKeys()));
        $parents = $this->guardians->parentsOf($ids);
        $changes = StudentStatusChange::query()->whereIn('student_id', $ids)->orderBy('effective_on')->orderBy('id')->get()->groupBy('student_id');
        $enrollments = StudentEnrollment::query()->with(['academicYear', 'schoolClass'])->whereIn('student_id', $ids)->get()->groupBy('student_id');
        $tcs = TransferCertificate::query()->whereIn('student_id', $ids)
            ->whereIn('status', [TcStatus::Issued->value, TcStatus::CancelPending->value, TcStatus::Cancelled->value])->orderBy('issued_on')->orderBy('id')->get()->groupBy('student_id');
        $amendments = $this->trail->fieldChanges('student', $ids, self::AMENDED);
        $classNames = $this->classNames($amendments);

        $entries = $students->map(fn (Student $student) => $this->entry(
            $student, $parents[$student->id] ?? [], $changes->get($student->id, collect()), $enrollments->get($student->id, collect()),
            $tcs->get($student->id, collect()), $amendments[$student->id] ?? [], $classNames, $language,
        ))->values()->all();

        return ['register' => ['from' => $from, 'to' => $to, 'count' => count($entries)], 'entries' => array_values($entries)];
    }

    /**
     * @param  array<string, ?string>  $parents
     * @param  Collection<int, StudentStatusChange>  $changes
     * @param  Collection<int, StudentEnrollment>  $enrollments
     * @param  Collection<int, TransferCertificate>  $tcs
     * @param  list<array{at: CarbonImmutable, field: string, from: mixed, to: mixed, reason: ?string}>  $amendments
     * @param  array<int, string>  $classNames
     * @return array<string, mixed>
     */
    private function entry(Student $student, array $parents, Collection $changes, Collection $enrollments, Collection $tcs, array $amendments, array $classNames, string $language): array
    {
        $word = fn (string $group, ?string $value) => $value === null ? null : __("students.tc.words.{$group}.{$value}", [], $language);
        $say = fn (string $key) => __("students.registers.words.{$key}", [], $language);
        $classOn = fn (CarbonImmutable $on) => $enrollments->first(fn (StudentEnrollment $e) => $on->betweenIncluded($e->academicYear->starts_on, $e->academicYear->ends_on))?->schoolClass->name;
        $dob = $student->date_of_birth->toDateString();
        $previous = $student->previous_school ?? [];
        // The leaving the columns show: the latest step out of studying, if the student is not studying now.
        $leaving = $student->status === StudentStatus::Active ? null
            : $changes->last(fn (StudentStatusChange $c) => $c->from_status === StudentStatus::Active && $c->to_status !== StudentStatus::Active);
        $tc = $tcs->last(fn (TransferCertificate $t) => $t->status !== TcStatus::Cancelled);

        return [
            'admission_no' => $student->admission_no,
            'admission_date' => $student->admission_date->toDateString(),
            'admitted_class' => $student->admittedClass->name,
            'full_name' => $student->full_name,
            'name_local' => $student->name_local,
            'gender' => $word('gender', $student->gender->value),
            'date_of_birth' => $dob,
            'date_of_birth_words' => DateInWords::say($dob, in_array($language, DateInWords::LANGUAGES, true) ? $language : 'en'),
            'father_name' => $parents['father'] ?? null,
            'mother_name' => $parents['mother'] ?? null,
            'guardian_name' => $parents['guardian'] ?? null,
            'occupation' => $parents['occupation'] ?? null,
            'address' => self::address($student->address),
            'nationality' => $student->nationality,
            'religion' => $word('religion', $student->religion?->value),
            'category' => $word('category', $student->category?->value),
            'community' => $student->community,
            'mother_tongue' => $student->mother_tongue,
            'emis' => $student->state_student_id,
            'previous_school' => self::join([$previous['name'] ?? null, $previous['last_class'] ?? null]),
            'previous_tc' => self::join([$previous['tc_no'] ?? null, isset($previous['left_on']) ? CarbonImmutable::parse($previous['left_on'])->format('d/m/Y') : null]),
            'standing' => $say("standing.{$student->status->value}"),
            'left_on' => $leaving?->effective_on->toDateString(),
            'left_class' => $leaving === null ? null : $classOn($leaving->effective_on),
            'left_reason' => $leaving?->reason,
            'tc_no' => $tc?->tc_no,
            'tc_issued_on' => $tc?->issued_on?->toDateString(),
            'history' => $changes->map(fn (StudentStatusChange $c) => [
                'on' => $c->effective_on->toDateString(),
                'step' => $say('steps.'.self::step($c)),
                'class' => $classOn($c->effective_on),
                'reason' => $c->reason,
            ])->values()->all(),
            'amendments' => array_map(fn (array $a) => [
                'on' => $a['at']->setTimezone('Asia/Kolkata')->toDateString(),
                'field' => $say("fields.{$a['field']}"),
                'from' => $this->value($a['field'], $a['from'], $classNames, $language),
                'to' => $this->value($a['field'], $a['to'], $classNames, $language),
                'reason' => $a['reason'],
            ], $amendments),
            'cancelled_tcs' => $tcs->filter(fn (TransferCertificate $t) => $t->status === TcStatus::Cancelled)
                ->map(fn (TransferCertificate $t) => ['number' => $t->tc_no, 'issued_on' => $t->issued_on?->toDateString(), 'reason' => $t->cancel_reason])->values()->all(),
        ];
    }

    /** What a step of the status history is called on the register. */
    private static function step(StudentStatusChange $change): string
    {
        return match ($change->to_status) {
            StudentStatus::Active => $change->from_status === StudentStatus::Alumni ? 'passing_out_undone' : 'readmitted',
            StudentStatus::Alumni => 'passed_out',
            StudentStatus::Transferred => $change->from_status === StudentStatus::Active ? 'transferred' : 'tc_after_leaving',
            default => $change->to_status->value,
        };
    }

    /**
     * An amended value as the register prints it: a class by name, a date as on paper, a word in the language.
     *
     * @param  array<int, string>  $classNames
     */
    private function value(string $field, mixed $value, array $classNames, string $language): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($field) {
            'admitted_class_id' => $classNames[(int) $value] ?? null,
            'admission_date', 'date_of_birth' => CarbonImmutable::parse((string) $value)->format('d/m/Y'),
            'gender', 'religion', 'category' => self::text(__('students.tc.words.'.$field.'.'.(is_scalar($value) ? (string) $value : ''), [], $language)),
            'previous_school' => self::join([self::text((is_array($value) ? $value : (array) json_decode(is_scalar($value) ? (string) $value : '', true))['name'] ?? null)]),
            default => is_scalar($value) ? (string) $value : null,
        };
    }

    /**
     * The names of the classes an amendment of the class admitted into mentions, archived ones too.
     *
     * @param  array<int, list<array{field: string, from: mixed, to: mixed}>>  $amendments
     * @return array<int, string>
     */
    private function classNames(array $amendments): array
    {
        $ids = [];
        foreach ($amendments as $list) {
            foreach ($list as $a) {
                if ($a['field'] === 'admitted_class_id') {
                    $ids[] = (int) $a['from'];
                    $ids[] = (int) $a['to'];
                }
            }
        }

        return $ids === [] ? [] : SchoolClass::query()->whereIn('id', array_unique($ids))->pluck('name', 'id')->all();
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /** @param  ?array<string, ?string>  $address */
    private static function address(?array $address): ?string
    {
        if ($address === null) {
            return null;
        }
        $place = self::join([$address['line'] ?? null, $address['city'] ?? null]);
        $pin = $address['pin_code'] ?? null;

        return $place === null ? $pin : ($pin === null || $pin === '' ? $place : "{$place} – {$pin}");
    }

    /** @param  list<?string>  $parts */
    private static function join(array $parts): ?string
    {
        $parts = array_filter($parts, fn (?string $p) => $p !== null && trim($p) !== '');

        return $parts === [] ? null : implode(', ', $parts);
    }
}
