<?php

namespace App\Modules\Students\Http\Controllers;

use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\House;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\Staff\Contracts\TeachingScope;
use App\Modules\Students\Actions\BulkUpdateStudents;
use App\Modules\Students\Actions\RequestCorrection;
use App\Modules\Students\Actions\SaveStudent;
use App\Modules\Students\Http\Requests\AdmitStudentRequest;
use App\Modules\Students\Http\Requests\BulkUpdateRequest;
use App\Modules\Students\Http\Requests\StudentRequest;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentCorrection;
use App\Modules\Students\Models\StudentEnrollment;
use App\Modules\Students\Models\StudentStatusChange;
use App\Modules\Students\StudentsServiceProvider;
use App\Modules\Students\Support\StudentList;
use App\Modules\Students\Support\TaughtStudents;
use App\Platform\CustomFields\CustomFields;
use App\Platform\CustomFields\Enums\FieldType;
use App\Platform\CustomFields\Models\CustomFieldDefinition;
use App\Platform\Files\FileStorage;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Imports\Exports;
use App\Platform\Modules\Modules;
use App\Platform\Tenancy\Models\State;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The school's students (decision 90). The list is of one academic year's enrollments, so class
 * and section always come from the year shown; a student's page shows every year.
 */
class StudentController
{
    public function __construct(private readonly Modules $modules) {}

    /**
     * One year's students (the current year unless `?year=`), by class, section and name; 50 a
     * page. Filters: StudentList. Those with the basic view (decision 97) get name, class and roll.
     */
    public function index(Request $request): JsonResponse
    {
        $year = $this->year($request);
        if ($year === null) {
            return response()->json(['data' => [], 'meta' => ['year' => null, 'total' => 0]]);
        }

        $whole = $this->wholeProfile($request);
        $page = StudentList::query($year, $request->query(), $whole || $this->ownOnly($request), $this->ownOnly($request) ? TaughtStudents::ofSignedIn() : null)
            ->with(['student', 'section.schoolClass', 'section.stream'])
            ->paginate(min(max($request->integer('per_page', 50), 10), 100));

        return response()->json([
            'data' => collect($page->items())->map(fn (StudentEnrollment $e) => [
                'id' => $e->student->ulid,
                'admission_no' => $e->student->admission_no,
                'name' => $e->student->full_name,
                'name_local' => $e->student->name_local,
                'gender' => $e->student->gender->value,
                'date_of_birth' => $whole || $this->ownOnly($request) ? $e->student->date_of_birth->toDateString() : null,
                'section' => $e->placement(),
                'roll_no' => $e->roll_no,
                'status' => $e->student->status->value,
            ])->all(),
            'meta' => ['year' => $year->ulid, 'total' => $page->total(), 'page' => $page->currentPage()],
        ]);
    }

    /**
     * The list as filtered, to Excel or CSV (decision 97): personal data, so it needs
     * data.export.personal and is logged; up to the engine's 1,000 rows.
     */
    public function export(Request $request, Exports $exports, CustomFields $customFields): Response
    {
        $year = $this->year($request) ?? abort(404);
        $format = $request->query('format', 'xlsx') === 'csv' ? 'csv' : 'xlsx';
        $enrollments = StudentList::query($year, $request->query(), true)
            ->with(['student', 'section.schoolClass', 'section.stream', 'house'])
            ->limit(Exports::MAX_ROWS + 1)->get();

        $fields = $customFields->definitions('student')
            ->filter(fn ($f) => ! $f->is_sensitive || $customFields->maySeeSensitive('student'))->values();
        $states = State::query()->pluck('name', 'gst_code');
        $named = fn (string $group, ?\BackedEnum $value) => $value === null ? null : __("students.export.{$group}.{$value->value}");

        $columns = [
            'admission_no' => __('students.export.columns.admission_no'),
            'name' => __('students.export.columns.name'),
            'name_local' => __('students.export.columns.name_local'),
            'section' => __('students.export.columns.section'),
            'roll_no' => __('students.export.columns.roll_no'),
            'house' => __('students.export.columns.house'),
            'gender' => __('students.export.columns.gender'),
            'date_of_birth' => __('students.export.columns.date_of_birth'),
            'admission_date' => __('students.export.columns.admission_date'),
            'blood_group' => __('students.export.columns.blood_group'),
            'category' => __('students.export.columns.category'),
            'community' => __('students.export.columns.community'),
            'religion' => __('students.export.columns.religion'),
            'mother_tongue' => __('students.export.columns.mother_tongue'),
            'aadhaar' => __('students.export.columns.aadhaar'),
            'apaar_id' => __('students.export.columns.apaar_id'),
            'pen' => __('students.export.columns.pen'),
            'state_student_id' => __('students.export.columns.state_student_id'),
            'is_rte' => __('students.export.columns.is_rte'),
            'cwsn' => __('students.export.columns.cwsn'),
            'address' => __('students.export.columns.address'),
            ...$fields->mapWithKeys(fn ($f) => ["custom.{$f->key}" => $f->label])->all(),
        ];

        $rows = $enrollments->map(function (StudentEnrollment $e) use ($fields, $states, $named) {
            $s = $e->student;
            $address = $s->address === null ? null : implode(', ', array_filter([
                $s->address['line'] ?? null, $s->address['city'] ?? null, isset($s->address['state']) ? ($states[$s->address['state']] ?? null) : null, $s->address['pin_code'] ?? null,
            ]));
            $custom = $s->customFieldValues();

            return [
                'admission_no' => $s->admission_no,
                'name' => $s->full_name,
                'name_local' => $s->name_local,
                'section' => $e->placement(),
                'roll_no' => $e->roll_no,
                'house' => $e->house?->name,
                'gender' => $named('genders', $s->gender),
                'date_of_birth' => $s->date_of_birth,
                'admission_date' => $s->admission_date,
                'blood_group' => $s->blood_group?->value,
                'category' => $named('categories', $s->category),
                'community' => $s->community,
                'religion' => $named('religions', $s->religion),
                'mother_tongue' => $s->mother_tongue,
                // Never the full number (decision 96): only as it is shown.
                'aadhaar' => $s->aadhaar_last4 === null ? null : "XXXX-XXXX-{$s->aadhaar_last4}",
                'apaar_id' => $s->apaar_id,
                'pen' => $s->pen,
                'state_student_id' => $s->state_student_id,
                'is_rte' => $s->is_rte,
                'cwsn' => $named('cwsn', $s->cwsn_type),
                'address' => $address,
                ...$fields->mapWithKeys(fn ($f) => ["custom.{$f->key}" => self::customValue($f, $custom[$f->key] ?? null)])->all(),
            ];
        });

        $filter = array_filter($request->only(['class', 'section', 'search', ...StudentList::DETAIL_FILTERS]), fn ($v) => $v !== null && $v !== '');

        return $exports->download(__('students.export.title', ['year' => $year->name]), $columns, $rows, $format, ['year' => $year->name, ...$filter], personal: true);
    }

    /**
     * One field set for several students of the year at once (decision 98). A house needs
     * students.enrollment.edit as well.
     */
    public function bulkUpdate(BulkUpdateRequest $request, BulkUpdateStudents $bulk): JsonResponse
    {
        /** @var array{year: string, students: list<string>, field: string, value: mixed} $data */
        $data = $request->validated();
        if ($data['field'] === 'house') {
            abort_unless((bool) $request->user()?->can('students.enrollment.edit'), 403);
        }
        $year = AcademicYear::query()->where('ulid', $data['year'])->firstOrFail();
        $changed = $bulk->handle($year, $data['students'], $data['field'], $data['value'], $this->userId($request));

        return response()->json(['data' => ['changed' => $changed, 'chosen' => count($data['students'])]]);
    }

    /** What the list's filters and the admission form choose from: the years with their sections, and the states. */
    public function choices(Request $request): JsonResponse
    {
        // A teacher's own view lists only the sections they teach in (decision 103).
        $taught = $this->ownOnly($request) ? TaughtStudents::ofSignedIn()->sections : null;
        $sections = Section::query()->active()->with(['schoolClass', 'stream'])
            ->when($taught !== null, fn ($q) => $q->whereIn('id', $taught ?? []))->get()->groupBy('academic_year_id');

        return response()->json(['data' => [
            'years' => AcademicYear::query()->orderByDesc('starts_on')->get()->map(fn (AcademicYear $y) => [
                'id' => $y->ulid,
                'name' => $y->name,
                'starts_on' => $y->starts_on->toDateString(),
                'ends_on' => $y->ends_on->toDateString(),
                'open' => ! $y->isClosed(),
                'is_current' => $y->is_current,
                'sections' => ($sections[$y->id] ?? collect())
                    ->sortBy(fn (Section $s) => sprintf('%04d %s %s', $s->schoolClass->level + 100, $s->stream?->name, $s->name), SORT_NATURAL | SORT_FLAG_CASE)
                    ->map(fn (Section $s) => ['id' => $s->ulid, 'label' => $s->label(), 'class' => ['id' => $s->schoolClass->ulid, 'name' => $s->schoolClass->name]])
                    ->values()->all(),
            ])->all(),
            'states' => State::query()->orderBy('name')->get()->map(fn (State $s) => ['code' => $s->gst_code, 'name' => $s->name])->all(),
            // For the list's house filter (decision 97).
            'houses' => House::query()->whereNull('archived_at')->orderBy('name')->get()->map(fn (House $h) => ['id' => $h->ulid, 'name' => $h->name])->all(),
        ]]);
    }

    public function store(AdmitStudentRequest $request, SaveStudent $save, FileStorage $files): JsonResponse
    {
        $student = $save->admit($request->validated(), $this->userId($request));

        return response()->json(['data' => $this->student($student->refresh(), $files)], 201);
    }

    public function show(Request $request, string $student, FileStorage $files): JsonResponse
    {
        $found = $this->find($student);
        if ($this->wholeProfile($request)) {
            return response()->json(['data' => $this->student($found, $files)]);
        }
        // A teacher sees the profile of the students they teach, and no one else's (decision 103).
        if ($this->ownOnly($request)) {
            abort_unless(TaughtStudents::ofSignedIn()->includes($found), 404);
            // Whether she is this student's class teacher, who also sees the guardians.
            $ownClass = StudentEnrollment::query()->where('student_id', $found->id)->whereIn('section_id', app(TeachingScope::class)->classTeacherSections())->exists();

            return response()->json(['data' => [...$this->student($found, $files), 'own' => true, 'own_class' => $ownClass]]);
        }

        return response()->json(['data' => $this->basic($found, $files)]);
    }

    public function update(StudentRequest $request, string $student, SaveStudent $save, FileStorage $files): JsonResponse
    {
        $saved = $save->update($this->find($student), $request->validated(), $this->userId($request));

        return response()->json(['data' => $this->student($saved->refresh(), $files)]);
    }

    private function year(Request $request): ?AcademicYear
    {
        $years = AcademicYear::query()->orderByDesc('starts_on')->get();

        return $request->filled('year')
            ? ($years->firstWhere('ulid', (string) $request->query('year')) ?? abort(404))
            : ($years->firstWhere('is_current', true) ?? $years->first());
    }

    /** Whether this person sees only the students they teach (decision 103). */
    private function ownOnly(Request $request): bool
    {
        $user = $request->user();

        return $user !== null && ! $user->can('students.profile.view') && $user->can('students.own.view');
    }

    /** Whether this person sees the whole profile, or only the basic view (decision 97). */
    private function wholeProfile(Request $request): bool
    {
        return (bool) $request->user()?->can('students.profile.view');
    }

    /** A custom field's value as a cell: a choice by its label, a file as attached. */
    private static function customValue(CustomFieldDefinition $field, mixed $value): mixed
    {
        $label = fn ($v) => collect($field->options ?? [])->firstWhere('value', $v)['label'] ?? $v;

        return match (true) {
            $value === null || $value === '' => null,
            $field->type === FieldType::File => __('students.export.attached'),
            $field->type === FieldType::Choice => $label($value),
            $field->type === FieldType::MultiChoice => implode(', ', array_map($label, (array) $value)),
            default => $value,
        };
    }

    /**
     * The basic view (decision 97): who the student is and where to find them, as the cashier,
     * the front office, the library, the nurse and the gate need it. Nothing else of the profile.
     *
     * @return array<string, mixed>
     */
    private function basic(Student $student, FileStorage $files): array
    {
        $full = $this->student($student, $files);

        return [
            ...array_intersect_key($full, array_flip(['id', 'admission_no', 'full_name', 'name_local', 'gender', 'status', 'photo'])),
            'enrollments' => array_map(fn (array $e) => array_intersect_key($e, array_flip(['id', 'year', 'section', 'status'])), $full['enrollments']),
            'basic' => true,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function statusHistory(Student $student): array
    {
        $changes = StudentStatusChange::query()->where('student_id', $student->id)->orderByDesc('id')->get();
        $names = app(UserDirectory::class)->names(array_values(array_unique($changes->pluck('changed_by')->map(fn ($v) => (int) $v)->all())));

        return array_values($changes->map(fn (StudentStatusChange $c) => [
            'from' => $c->from_status->value, 'to' => $c->to_status->value, 'on' => $c->effective_on->toDateString(),
            'reason' => $c->reason, 'by' => $names[$c->changed_by] ?? null,
        ])->all());
    }

    /**
     * The correction waiting for the Principal (decision 98), if any.
     *
     * @return ?array<string, mixed>
     */
    private function correction(Student $student): ?array
    {
        $waiting = RequestCorrection::waiting($student);
        if ($waiting === null) {
            return null;
        }

        return [
            'id' => $waiting->ulid,
            // In the form's order: PostgreSQL keeps jsonb keys in its own.
            'changes' => array_map(
                fn (array $change) => ['from' => $change['from'], 'to' => $change['to']],
                array_filter(array_merge(array_fill_keys(StudentCorrection::FIELDS, null), $waiting->changes)),
            ),
            'reason' => $waiting->reason,
            'requested_by' => app(UserDirectory::class)->names([$waiting->requested_by])[$waiting->requested_by] ?? null,
            'requested_on' => $waiting->created_at->setTimezone('Asia/Kolkata')->toDateString(),
        ];
    }

    private function find(string $ulid): Student
    {
        return Student::query()->where('ulid', $ulid)->firstOrFail();
    }

    private function userId(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }

    /** @return array<string, mixed> */
    private function student(Student $student, FileStorage $files): array
    {
        $student->load(['admittedClass', 'photo', 'enrollments.academicYear', 'enrollments.section.schoolClass', 'enrollments.section.stream']);
        $photo = $student->photo;
        $state = isset($student->address['state']) ? State::query()->where('gst_code', $student->address['state'])->value('name') : null;

        return [
            'id' => $student->ulid,
            'admission_no' => $student->admission_no,
            'admission_date' => $student->admission_date->toDateString(),
            'admitted_class' => $student->admittedClass->name,
            'full_name' => $student->full_name,
            'name_local' => $student->name_local,
            'date_of_birth' => $student->date_of_birth->toDateString(),
            'gender' => $student->gender->value,
            'blood_group' => $student->blood_group?->value,
            'category' => $student->category?->value,
            'religion' => $student->religion?->value,
            'community' => $student->community,
            'mother_tongue' => $student->mother_tongue,
            'nationality' => $student->nationality,
            'aadhaar_last4' => $student->aadhaar_last4,
            // Whether the whole number is kept (decision 96); it is shown only through /aadhaar.
            'aadhaar_full' => $student->aadhaar_no_hash !== null && $this->modules->enabled(StudentsServiceProvider::FULL_AADHAAR),
            'apaar_id' => $student->apaar_id,
            'pen' => $student->pen,
            'state_student_id' => $student->state_student_id,
            'is_rte' => $student->is_rte,
            'cwsn_type' => $student->cwsn_type?->value,
            'is_minority' => $student->is_minority,
            'is_bpl' => $student->is_bpl,
            'is_single_girl_child' => $student->is_single_girl_child,
            'address' => $student->address === null ? null : [...$student->address, 'state_name' => $state],
            'previous_school' => $student->previous_school,
            'status' => $student->status->value,
            'photo' => $photo === null ? null : [
                'id' => $photo->ulid,
                'url' => $photo->isScannedClean() ? $files->downloadUrl($photo, thumbnail: $photo->thumbnail_path !== null)['url'] : null,
            ],
            'custom_fields' => $student->customFieldValues(),
            'correction' => $this->correction($student),
            // Leaving and coming back (decision 106), newest first.
            'status_history' => $this->statusHistory($student),
            'enrollments' => $student->enrollments->sortByDesc(fn (StudentEnrollment $e) => $e->academicYear->starts_on)->values()->map(fn (StudentEnrollment $e) => [
                'id' => $e->ulid,
                'year' => ['id' => $e->academicYear->ulid, 'name' => $e->academicYear->name, 'open' => ! $e->academicYear->isClosed()],
                'section' => ['id' => $e->section->ulid, 'label' => $e->placement()],
                'status' => $e->status->value,
                'joined_on' => $e->joined_on->toDateString(),
                'left_on' => $e->left_on?->toDateString(),
            ])->all(),
        ];
    }
}
