<?php

namespace App\Modules\Students\Imports;

use App\Modules\Guardians\Contracts\StudentGuardians;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\SchoolSetup\Models\Stream;
use App\Modules\Students\Actions\SaveStudent;
use App\Modules\Students\Enums\EnrollmentStatus;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\BatchStudent;
use App\Modules\Students\Models\EnrollmentEvent;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentCorrection;
use App\Modules\Students\Models\StudentDocument;
use App\Modules\Students\Models\StudentEnrollment;
use App\Modules\Students\Models\StudentMedical;
use App\Modules\Students\StudentsServiceProvider;
use App\Modules\Students\Support\AadhaarNumber;
use App\Platform\Imports\Contracts\Importer;
use App\Platform\Imports\Enums\ColumnType;
use App\Platform\Imports\ImportColumn;
use App\Platform\Imports\ImportContext;
use App\Platform\Imports\RowCheck;
use App\Platform\Imports\Values;
use App\Platform\Modules\Modules;
use App\Platform\Tenancy\Models\State;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Students with their parents, from a spreadsheet (decision 104; plan, Phase 2 M4). Each row
 * admits a student into a section of the current academic year, as Admit a student does, and
 * links a father, a mother and another guardian where given: the organization's guardian of the
 * same mobile number and name, or a new one. A rolled-back row's student is cancelled, never
 * deleted, and their parents unlinked.
 */
final class StudentImporter implements Importer
{
    /** @var array<string, ?Section> */
    private array $sections = [];

    private ?AcademicYear $year = null;

    private bool $yearRead = false;

    /** @var array<string, string> the parents of earlier rows of the file, by mobile number */
    private array $fileGuardians = [];

    public function __construct(private readonly SaveStudent $save, private readonly StudentGuardians $guardians) {}

    public function columns(): array
    {
        $c = fn (string $key) => "students.import.columns.{$key}";

        return [
            new ImportColumn('admission_no', $c('admission_no'), example: '0412', aliases: ['Admission No', 'Adm No', 'Admn No', 'Admission number', 'Admission no.'], maxLength: 40),
            new ImportColumn('admission_date', $c('admission_date'), ColumnType::Date, required: true, example: '03/06/2019', aliases: ['DOA', 'Date of admission', 'Admitted on']),
            new ImportColumn('class', $c('class'), ColumnType::Lookup, required: true, example: 'Class 6', aliases: ['Std', 'Standard', 'Grade']),
            new ImportColumn('section', $c('section'), required: true, example: 'A', aliases: ['Sec', 'Division', 'Div'], maxLength: 20),
            new ImportColumn('stream', $c('stream'), ColumnType::Lookup, example: 'Science', aliases: ['Group']),
            new ImportColumn('full_name', $c('full_name'), required: true, example: 'Kavya M', aliases: ['Name', 'Student name', 'Name of the student'], maxLength: 150),
            new ImportColumn('name_local', $c('name_local'), example: 'காவ்யா மு', aliases: ['Name in Tamil', 'Tamil name', 'Name in Hindi'], maxLength: 150),
            new ImportColumn('date_of_birth', $c('date_of_birth'), ColumnType::Date, required: true, example: '14/03/2015', aliases: ['DOB', 'Birth date']),
            new ImportColumn('gender', $c('gender'), ColumnType::Choice, required: true, example: 'Girl', options: [
                'male' => ['M', 'Male', 'Boy', 'B'], 'female' => ['F', 'Female', 'Girl', 'G'], 'transgender' => ['T', 'TG', 'Transgender', 'Third gender'],
            ], aliases: ['Sex']),
            new ImportColumn('blood_group', $c('blood_group'), ColumnType::Choice, example: 'B+', options: [
                'A+' => ['A positive', 'A +ve', 'A pos'], 'A-' => ['A negative', 'A -ve'], 'B+' => ['B positive', 'B +ve', 'B pos'], 'B-' => ['B negative', 'B -ve'],
                'AB+' => ['AB positive', 'AB +ve'], 'AB-' => ['AB negative', 'AB -ve'], 'O+' => ['O positive', 'O +ve', 'O pos'], 'O-' => ['O negative', 'O -ve'],
            ]),
            new ImportColumn('category', $c('category'), ColumnType::Choice, example: 'OBC', options: [
                'general' => ['General', 'GEN', 'OC', 'Open'], 'obc' => ['OBC', 'BC', 'MBC', 'BCM'], 'sc' => ['SC', 'SCA'], 'st' => ['ST'], 'ews' => ['EWS'],
            ], aliases: ['Social category', 'Caste category']),
            new ImportColumn('community', $c('community'), example: 'BC', aliases: ['Caste'], maxLength: 60),
            new ImportColumn('religion', $c('religion'), ColumnType::Choice, example: 'Hindu', options: [
                'hindu' => ['Hindu', 'Hinduism'], 'muslim' => ['Muslim', 'Islam'], 'christian' => ['Christian', 'Christianity'], 'sikh' => ['Sikh'],
                'buddhist' => ['Buddhist'], 'jain' => ['Jain'], 'parsi' => ['Parsi', 'Zoroastrian'], 'other' => ['Other', 'Others'],
            ]),
            new ImportColumn('mother_tongue', $c('mother_tongue'), example: 'Tamil', maxLength: 40),
            new ImportColumn('nationality', $c('nationality'), example: 'Indian', maxLength: 40),
            new ImportColumn('aadhaar', $c('aadhaar'), example: '4821', aliases: ['Aadhaar No', 'Aadhaar number', 'UID'], maxLength: 20),
            new ImportColumn('apaar_id', $c('apaar_id'), example: '123456789012', aliases: ['APAAR', 'APAAR ID'], maxLength: 20),
            new ImportColumn('pen', $c('pen'), example: '12345678901', aliases: ['PEN', 'Permanent Education Number'], maxLength: 20),
            new ImportColumn('state_student_id', $c('state_student_id'), example: '3302012345678', aliases: ['EMIS', 'EMIS No', 'EMIS number', 'SATS', 'Student ID'], maxLength: 30),
            new ImportColumn('is_rte', $c('is_rte'), ColumnType::YesNo, example: 'No', aliases: ['RTE']),
            new ImportColumn('address_line', $c('address_line'), example: '12, Gandhi Street, T. Nagar', aliases: ['Address', 'Door no and street'], maxLength: 300),
            new ImportColumn('city', $c('city'), example: 'Chennai', aliases: ['Town', 'Village'], maxLength: 100),
            new ImportColumn('state', $c('state'), ColumnType::Lookup, example: 'Tamil Nadu'),
            new ImportColumn('pin_code', $c('pin_code'), example: '600017', aliases: ['PIN', 'Pincode', 'Postal code'], rules: ['regex:/^[1-9][0-9]{5}$/'], maxLength: 10),
            new ImportColumn('previous_school', $c('previous_school'), example: 'Sunbeam Matriculation School', aliases: ['Previous school name', 'Last school'], maxLength: 150),
            new ImportColumn('father_name', $c('father_name'), example: 'R. Murugan', aliases: ["Father's name", 'Father'], maxLength: 150),
            new ImportColumn('father_mobile', $c('father_mobile'), ColumnType::Mobile, example: '9840012345', aliases: ["Father's mobile", 'Father mobile no', 'Father phone']),
            new ImportColumn('father_email', $c('father_email'), ColumnType::Email, aliases: ["Father's email"]),
            new ImportColumn('father_occupation', $c('father_occupation'), example: 'Bank clerk', aliases: ["Father's occupation"], maxLength: 100),
            new ImportColumn('mother_name', $c('mother_name'), example: 'S. Lakshmi', aliases: ["Mother's name", 'Mother'], maxLength: 150),
            new ImportColumn('mother_mobile', $c('mother_mobile'), ColumnType::Mobile, example: '9840054321', aliases: ["Mother's mobile", 'Mother mobile no', 'Mother phone']),
            new ImportColumn('mother_email', $c('mother_email'), ColumnType::Email, aliases: ["Mother's email"]),
            new ImportColumn('mother_occupation', $c('mother_occupation'), example: 'Teacher', aliases: ["Mother's occupation"], maxLength: 100),
            new ImportColumn('guardian_name', $c('guardian_name'), aliases: ["Guardian's name", 'Guardian'], maxLength: 150),
            new ImportColumn('guardian_mobile', $c('guardian_mobile'), ColumnType::Mobile, aliases: ["Guardian's mobile", 'Guardian phone']),
        ];
    }

    public function customFieldEntity(): string
    {
        return 'student';
    }

    public function lookup(string $column, string $text): int|string|null
    {
        $wanted = Values::comparable($text);
        $match = fn (iterable $items, callable ...$fields) => collect($items)->first(fn ($item) => collect($fields)->contains(fn (callable $f) => Values::comparable((string) $f($item)) === $wanted));

        return match ($column) {
            'class' => $match(SchoolClass::query()->whereNull('archived_at')->get(), fn (SchoolClass $c) => $c->name, fn (SchoolClass $c) => $c->code)?->id,
            'stream' => $match(Stream::query()->whereNull('archived_at')->get(), fn (Stream $s) => $s->name)?->id,
            'state' => $match(State::query()->get(), fn (State $s) => $s->name, fn (State $s) => $s->gst_code)?->gst_code,
            default => null,
        };
    }

    public function check(array $values, int $rowNo, ImportContext $context): RowCheck
    {
        $check = new RowCheck;
        $year = $this->year();
        if ($year === null) {
            return $check->error('row', __('students.import.no_year'));
        }
        if ($year->isClosed()) {
            return $check->error('row', __('students.year_closed', ['year' => $year->name]));
        }

        $section = $this->section((int) $values['class'], isset($values['stream']) ? (int) $values['stream'] : null, (string) $values['section']);
        if ($section === null) {
            $check->error('section', __('students.import.section_unknown', ['section' => $values['section'], 'year' => $year->name]));
        } elseif ($section->archived_at !== null) {
            $check->error('section', __('students.section_archived', ['section' => $section->label()]));
        }

        $admitted = CarbonImmutable::parse((string) $values['admission_date']);
        if ($admitted->greaterThan($year->ends_on)) {
            $check->error('admission_date', __('students.admitted_after_year', ['year' => $year->name]));
        }
        if (CarbonImmutable::parse((string) $values['date_of_birth'])->greaterThanOrEqualTo($admitted)) {
            $check->error('date_of_birth', __('students.born_before_admission'));
        }

        $number = $values['admission_no'] ?? null;
        if ($number !== null) {
            if (preg_match('/^[A-Za-z0-9\/\-_. ]+$/', (string) $number) !== 1) {
                $check->error('admission_no', __('students.import.admission_no_invalid'));
            } elseif (Student::query()->whereLike('admission_no', addcslashes((string) $number, '%_\\'))->exists()) {
                $check->error('admission_no', __('students.admission_no_taken', ['number' => $number]));
            } elseif (($earlier = $context->seen('admission_no', (string) $number, $rowNo)) !== null) {
                $check->error('admission_no', __('students.import.same_as_row', ['row' => $earlier]));
            }
        }

        $aadhaar = self::digits($values['aadhaar'] ?? null);
        if ($aadhaar !== null && ! (strlen($aadhaar) === 4 || (strlen($aadhaar) === 12 && AadhaarNumber::valid($aadhaar)))) {
            $check->error('aadhaar', __('students.import.aadhaar_invalid'));
        }
        foreach (['apaar_id' => 12, 'pen' => 11] as $field => $length) {
            $id = self::digits($values[$field] ?? null);
            if ($id === null) {
                continue;
            }
            if (strlen($id) !== $length) {
                $check->error($field, __("students.digits.{$field}"));
            } elseif (Student::query()->where($field, $id)->exists()) {
                $check->error($field, __("students.taken.{$field}"));
            } elseif (($earlier = $context->seen($field, $id, $rowNo)) !== null) {
                $check->error($field, __('students.import.same_as_row', ['row' => $earlier]));
            }
        }

        foreach (['father', 'mother', 'guardian'] as $who) {
            $name = $values["{$who}_name"] ?? null;
            $mobile = $values["{$who}_mobile"] ?? null;
            if ($name === null && $mobile !== null) {
                $check->error("{$who}_name", __('students.import.guardian_name_needed'));
            }
            if ($name === null || $mobile === null) {
                continue;
            }
            // A number already in the school, or given earlier in this file, under another name.
            $earlier = $this->fileGuardians[(string) $mobile] ?? null;
            $other = $this->guardians->otherWithMobile((string) $mobile, (string) $name)
                ?? ($earlier !== null && self::plain($earlier) !== self::plain((string) $name) ? $earlier : null);
            if ($other !== null) {
                $check->warn(__('students.import.guardian_number_shared', ['name' => $name, 'other' => $other]));
            }
            $this->fileGuardians[(string) $mobile] ??= (string) $name;
        }

        // The same student twice: a name and date of birth already in the school, or earlier in the file.
        $key = mb_strtolower((string) $values['full_name']).'|'.$values['date_of_birth'];
        if (($earlier = $context->seen('student', $key, $rowNo)) !== null) {
            $check->warn(__('students.import.same_student_as_row', ['row' => $earlier]));
        } elseif (Student::query()->whereLike('full_name', addcslashes((string) $values['full_name'], '%_\\'))->whereDate('date_of_birth', (string) $values['date_of_birth'])->exists()) {
            $check->warn(__('students.import.same_student_here'));
        }

        return $check;
    }

    public function persist(array $values, ImportContext $context): Model
    {
        $year = $this->year() ?? throw new LogicException('Checked rows have a current year.');
        $section = $this->section((int) $values['class'], isset($values['stream']) ? (int) $values['stream'] : null, (string) $values['section'])
            ?? throw new LogicException('Checked rows have a section.');
        $aadhaar = self::digits($values['aadhaar'] ?? null);
        $full = $aadhaar !== null && strlen($aadhaar) === 12 && app(Modules::class)->enabled(StudentsServiceProvider::FULL_AADHAAR);

        $student = $this->save->admit([
            'section' => $section->ulid,
            'admission_no' => $values['admission_no'] ?? null,
            'admission_date' => $values['admission_date'],
            'full_name' => $values['full_name'],
            'name_local' => $values['name_local'] ?? null,
            'date_of_birth' => $values['date_of_birth'],
            'gender' => $values['gender'],
            'blood_group' => $values['blood_group'] ?? null,
            'category' => $values['category'] ?? null,
            'religion' => $values['religion'] ?? null,
            'community' => $values['community'] ?? null,
            'mother_tongue' => $values['mother_tongue'] ?? null,
            'nationality' => $values['nationality'] ?? null,
            // Without the full number switched on (decision 96), only its last four digits are kept.
            'aadhaar_last4' => $aadhaar === null ? null : substr($aadhaar, -4),
            'aadhaar' => $full ? $aadhaar : null,
            'apaar_id' => self::digits($values['apaar_id'] ?? null),
            'pen' => self::digits($values['pen'] ?? null),
            'state_student_id' => $values['state_student_id'] ?? null,
            'is_rte' => (bool) ($values['is_rte'] ?? false),
            'address' => ['line' => $values['address_line'] ?? null, 'city' => $values['city'] ?? null, 'state' => $values['state'] ?? null, 'pin_code' => $values['pin_code'] ?? null],
            'previous_school' => ['name' => $values['previous_school'] ?? null],
            'custom_fields' => (array) ($values['custom_fields'] ?? []),
        ], $context->batch->started_by);

        foreach (['father' => 'father', 'mother' => 'mother', 'guardian' => 'guardian'] as $who => $relation) {
            if (($values["{$who}_name"] ?? null) !== null) {
                $this->guardians->link($student, [
                    'full_name' => (string) $values["{$who}_name"],
                    'mobile' => $values["{$who}_mobile"] ?? null,
                    'email' => $values["{$who}_email"] ?? null,
                    'occupation' => $values["{$who}_occupation"] ?? null,
                ], $relation);
            }
        }

        return $student;
    }

    /** Used since: changed by hand, or given anything an import does not give. */
    public function inUse(Model $record): bool
    {
        if (! $record instanceof Student) {
            return true;
        }
        $enrollments = StudentEnrollment::query()->where('student_id', $record->id)->get();
        $ids = $enrollments->pluck('id');

        return ($record->created_at !== null && $record->updated_at?->greaterThan($record->created_at->addMinute()) === true)
            || $enrollments->contains(fn (StudentEnrollment $e) => $e->roll_no !== null || $e->house_id !== null)
            || EnrollmentEvent::query()->whereIn('student_enrollment_id', $ids)->exists()
            || BatchStudent::query()->whereIn('student_enrollment_id', $ids)->exists()
            || StudentDocument::query()->where('student_id', $record->id)->exists()
            || StudentMedical::query()->where('student_id', $record->id)->exists()
            || StudentCorrection::query()->where('student_id', $record->id)->exists();
    }

    /** Cancels the admission (rule 7: never deleted) and unlinks the parents; the guardians stay. */
    public function undo(Model $record): void
    {
        if (! $record instanceof Student) {
            return;
        }
        $userId = (int) auth()->id();
        $this->guardians->endAll($record, __('students.import.rolled_back'), $userId);
        foreach (StudentEnrollment::query()->where('student_id', $record->id)->get() as $enrollment) {
            $enrollment->forceFill(['status' => EnrollmentStatus::Cancelled])->save();
        }
        $record->forceFill(['status' => StudentStatus::Cancelled])->save();
    }

    private function year(): ?AcademicYear
    {
        if (! $this->yearRead) {
            $this->yearRead = true;
            $this->year = AcademicYear::query()->where('is_current', true)->first();
        }

        return $this->year;
    }

    /** The current year's section of this class (and stream) by its name, ignoring case and spaces. */
    private function section(int $classId, ?int $streamId, string $name): ?Section
    {
        $year = $this->year();
        if ($year === null) {
            return null;
        }
        $key = "{$classId}|{$streamId}|".Values::comparable($name);
        if (! array_key_exists($key, $this->sections)) {
            $found = Section::query()->with(Section::WITH)->where('academic_year_id', $year->id)->where('school_class_id', $classId)
                ->when($streamId !== null, fn ($q) => $q->where('stream_id', $streamId))->get()
                ->filter(fn (Section $s) => Values::comparable($s->name) === Values::comparable($name));
            // Without a stream, a name two streams share is not enough.
            $this->sections[$key] = $found->count() === 1 ? $found->first() : null;
        }

        return $this->sections[$key];
    }

    /** A name as guardians compare them: "R. Murugan" and "R Murugan" are one. */
    private static function plain(string $name): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($name));
    }

    private static function digits(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $digits = preg_replace('/[\s\-]/', '', (string) $value) ?? '';

        return $digits === '' ? null : $digits;
    }
}
