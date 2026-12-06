<?php

namespace App\Modules\Students\Actions;

use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentDocument;
use App\Modules\Students\StudentsServiceProvider;
use App\Platform\Files\FileStorage;
use App\Platform\Files\Models\StoredFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The student's documents (decision 95): added with their file, verified, and removed with a reason. */
final class SaveStudentDocument
{
    public function __construct(private readonly FileStorage $files) {}

    /** @param  array{kind: string, title?: ?string, number?: ?string, file: string}  $data */
    public function add(Student $student, array $data, int $userId): StudentDocument
    {
        $file = StoredFile::query()->where('ulid', $data['file'])->first();
        if ($file === null || $file->category !== StudentsServiceProvider::DOCUMENT_FILES || ! $file->isUploaded()
            || $file->uploaded_by !== $userId || $file->owner_type !== null) {
            throw ValidationException::withMessages(['file' => __('students.documents.file_invalid')]);
        }

        return DB::transaction(function () use ($student, $data, $file) {
            $document = StudentDocument::query()->create([
                'student_id' => $student->id, 'kind' => $data['kind'], 'title' => $data['title'] ?? null,
                'number' => $data['number'] ?? null, 'file_id' => $file->id,
            ]);
            $this->files->attach($file, $document);

            return $document;
        });
    }

    public function verify(StudentDocument $document, int $userId): StudentDocument
    {
        $this->assertKept($document);
        if ($document->verified_at === null) {
            $document->forceFill(['verified_at' => now(), 'verified_by' => $userId])->save();
        }

        return $document;
    }

    public function remove(StudentDocument $document, string $reason, int $userId): StudentDocument
    {
        $this->assertKept($document);
        $document->forceFill(['removed_at' => now(), 'removed_by' => $userId, 'removed_reason' => $reason])->save();

        return $document;
    }

    private function assertKept(StudentDocument $document): void
    {
        if ($document->removed_at !== null) {
            throw ValidationException::withMessages(['document' => __('students.documents.removed')]);
        }
    }
}
