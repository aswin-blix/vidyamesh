<?php

namespace App\Modules\Students\Http\Controllers;

use App\Modules\Students\Actions\SaveMedical;
use App\Modules\Students\Actions\SaveStudentDocument;
use App\Modules\Students\Actions\ShowFullAadhaar;
use App\Modules\Students\Http\Requests\MedicalRequest;
use App\Modules\Students\Http\Requests\StudentDocumentRequest;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentDocument;
use App\Modules\Students\Models\StudentMedical;
use App\Platform\Files\FileStorage;
use App\Platform\Identity\Store\UserDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** A student's medical details and documents (decision 95), and the full Aadhaar number (decision 96). */
class StudentRecordsController
{
    /** Shown only when asked for: every call is logged. */
    public function medical(string $student, SaveMedical $medical): JsonResponse
    {
        return response()->json(['data' => $this->presentMedical($medical->show($this->student($student)))]);
    }

    /** The full Aadhaar number (decision 96): every call is logged. */
    public function aadhaar(string $student, ShowFullAadhaar $aadhaar): JsonResponse
    {
        $number = $aadhaar->show($this->student($student));
        abort_if($number === null, 404);

        return response()->json(['data' => ['aadhaar' => $number]]);
    }

    public function saveMedical(MedicalRequest $request, string $student, SaveMedical $medical): JsonResponse
    {
        return response()->json(['data' => $this->presentMedical($medical->save($this->student($student), $request->validated()))]);
    }

    public function documents(string $student, FileStorage $files, UserDirectory $users): JsonResponse
    {
        return response()->json(['data' => $this->presentDocuments($this->student($student), $files, $users)]);
    }

    public function addDocument(StudentDocumentRequest $request, string $student, SaveStudentDocument $save, FileStorage $files, UserDirectory $users): JsonResponse
    {
        $found = $this->student($student);
        /** @var array{kind: string, title?: ?string, number?: ?string, file: string} $data */
        $data = $request->validated();
        $save->add($found, $data, $this->userId($request));

        return response()->json(['data' => $this->presentDocuments($found, $files, $users)], 201);
    }

    public function verifyDocument(Request $request, string $document, SaveStudentDocument $save, FileStorage $files, UserDirectory $users): JsonResponse
    {
        $found = $this->document($document);
        $save->verify($found, $this->userId($request));

        return response()->json(['data' => $this->presentDocuments($found->student, $files, $users)]);
    }

    public function removeDocument(Request $request, string $document, SaveStudentDocument $save, FileStorage $files, UserDirectory $users): JsonResponse
    {
        $reason = trim((string) $request->input('reason', ''));
        if ($reason === '' || mb_strlen($reason) > 300) {
            throw ValidationException::withMessages(['reason' => __('students.documents.reason_needed')]);
        }
        $found = $this->document($document);
        $save->remove($found, $reason, $this->userId($request));

        return response()->json(['data' => $this->presentDocuments($found->student, $files, $users)]);
    }

    private function student(string $ulid): Student
    {
        return Student::query()->where('ulid', $ulid)->firstOrFail();
    }

    private function document(string $ulid): StudentDocument
    {
        return StudentDocument::query()->with('student')->where('ulid', $ulid)->firstOrFail();
    }

    private function userId(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }

    /** @return array<string, ?string> */
    private function presentMedical(?StudentMedical $medical): array
    {
        return array_combine(StudentMedical::FIELDS, array_map(fn (string $f) => $medical?->getAttribute($f), StudentMedical::FIELDS));
    }

    /** @return list<array<string, mixed>> kept documents first, then removed ones; newest first */
    private function presentDocuments(Student $student, FileStorage $files, UserDirectory $users): array
    {
        $documents = StudentDocument::query()->with('file')->where('student_id', $student->id)->get()
            ->sortBy([fn (StudentDocument $a, StudentDocument $b) => [$a->removed_at !== null, -$a->id] <=> [$b->removed_at !== null, -$b->id]])->values();
        $names = $users->names(array_values(array_unique(array_map('intval', array_filter([...$documents->pluck('verified_by')->all(), ...$documents->pluck('removed_by')->all()])))));

        return array_values($documents->map(fn (StudentDocument $d) => [
            'id' => $d->ulid,
            'kind' => $d->kind->value,
            'title' => $d->title,
            'number' => $d->number,
            'file' => [
                'id' => $d->file->ulid, 'name' => $d->file->original_name, 'type' => $d->file->mime,
                'url' => $d->file->isScannedClean() ? $files->downloadUrl($d->file)['url'] : null,
            ],
            'verified_on' => $d->verified_at?->setTimezone('Asia/Kolkata')->toDateString(),
            'verified_by' => $d->verified_by === null ? null : ($names[$d->verified_by] ?? null),
            'removed_on' => $d->removed_at?->setTimezone('Asia/Kolkata')->toDateString(),
            'removed_reason' => $d->removed_reason,
            'removed_by' => $d->removed_by === null ? null : ($names[$d->removed_by] ?? null),
        ])->all());
    }
}
