<?php

namespace App\Modules\Students\Http\Controllers;

use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\Students\Actions\SaveStudent;
use App\Modules\Students\Http\Requests\AdmitStudentRequest;
use App\Modules\Students\Http\Requests\StudentRequest;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentEnrollment;
use App\Modules\Students\StudentsServiceProvider;
use App\Platform\Files\FileStorage;
use App\Platform\Modules\Modules;
use App\Platform\Tenancy\Models\State;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The school's students (decision 90). The list is of one academic year's enrollments, so class
 * and section always come from the year shown; a student's page shows every year.
 */
class StudentController
{
    public function __construct(private readonly Modules $modules) {}

    /** One year's students (the current year unless `?year=`), by class, section and name; 50 a page. */
    public function index(Request $request): JsonResponse
    {
        $years = AcademicYear::query()->orderByDesc('starts_on')->get();
        $year = $request->filled('year')
            ? ($years->firstWhere('ulid', (string) $request->query('year')) ?? abort(404))
            : ($years->firstWhere('is_current', true) ?? $years->first());
        if ($year === null) {
            return response()->json(['data' => [], 'meta' => ['year' => null, 'total' => 0]]);
        }

        $search = trim((string) $request->query('search', ''));
        $query = StudentEnrollment::query()
            ->join('students', 'students.id', '=', 'student_enrollments.student_id')
            ->join('sections', 'sections.id', '=', 'student_enrollments.section_id')
            ->join('school_classes', 'school_classes.id', '=', 'student_enrollments.school_class_id')
            ->where('student_enrollments.academic_year_id', $year->id)
            ->when($request->filled('class'), fn ($q) => $q->where('school_classes.ulid', (string) $request->query('class')))
            ->when($request->filled('section'), fn ($q) => $q->where('sections.ulid', (string) $request->query('section')))
            ->when($search !== '', function ($q) use ($search) {
                $escaped = addcslashes($search, '%_\\');
                $q->where(fn ($q) => $q->whereLike('students.full_name', "%{$escaped}%")
                    ->orWhereLike('students.name_local', "%{$escaped}%")
                    ->orWhereLike('students.admission_no', $escaped));
            })
            ->select('student_enrollments.*')
            ->orderBy('school_classes.level')->orderBy('sections.name')
            // In one section, by roll number (PostgreSQL puts those without one last), then name.
            ->when($request->filled('section'), fn ($q) => $q->orderBy('student_enrollments.roll_no'))
            ->orderBy('students.full_name');

        $page = $query->with(['student', 'section.schoolClass', 'section.stream'])->paginate(min(max($request->integer('per_page', 50), 10), 100));

        return response()->json([
            'data' => collect($page->items())->map(fn (StudentEnrollment $e) => [
                'id' => $e->student->ulid,
                'admission_no' => $e->student->admission_no,
                'name' => $e->student->full_name,
                'name_local' => $e->student->name_local,
                'gender' => $e->student->gender->value,
                'date_of_birth' => $e->student->date_of_birth->toDateString(),
                'section' => $e->placement(),
                'roll_no' => $e->roll_no,
                'status' => $e->student->status->value,
            ])->all(),
            'meta' => ['year' => $year->ulid, 'total' => $page->total(), 'page' => $page->currentPage()],
        ]);
    }

    /** What the list's filters and the admission form choose from: the years with their sections, and the states. */
    public function choices(): JsonResponse
    {
        $sections = Section::query()->active()->with(['schoolClass', 'stream'])->get()->groupBy('academic_year_id');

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
        ]]);
    }

    public function store(AdmitStudentRequest $request, SaveStudent $save, FileStorage $files): JsonResponse
    {
        $student = $save->admit($request->validated(), $this->userId($request));

        return response()->json(['data' => $this->student($student->refresh(), $files)], 201);
    }

    public function show(string $student, FileStorage $files): JsonResponse
    {
        return response()->json(['data' => $this->student($this->find($student), $files)]);
    }

    public function update(StudentRequest $request, string $student, SaveStudent $save, FileStorage $files): JsonResponse
    {
        $saved = $save->update($this->find($student), $request->validated(), $this->userId($request));

        return response()->json(['data' => $this->student($saved->refresh(), $files)]);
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
