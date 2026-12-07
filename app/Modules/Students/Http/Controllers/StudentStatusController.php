<?php

namespace App\Modules\Students\Http\Controllers;

use App\Modules\Students\Actions\ChangeStudentStatus;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Http\Requests\LeaveRequest;
use App\Modules\Students\Http\Requests\ReadmitRequest;
use App\Modules\Students\Models\Student;
use App\Platform\Files\FileStorage;
use Illuminate\Http\JsonResponse;

/** Withdrawal, strike-off and re-admission (decision 106). The student's page is answered again. */
class StudentStatusController
{
    public function leave(LeaveRequest $request, string $student, ChangeStudentStatus $change, StudentController $students, FileStorage $files): JsonResponse
    {
        $found = $this->find($student);
        $change->leave($found, StudentStatus::from((string) $request->validated('status')), (string) $request->validated('effective_on'), trim((string) $request->validated('reason')), (int) $request->user()?->getAuthIdentifier());

        return $students->show($request, $found->ulid, $files);
    }

    public function readmit(ReadmitRequest $request, string $student, ChangeStudentStatus $change, StudentController $students, FileStorage $files): JsonResponse
    {
        $found = $this->find($student);
        $change->readmit($found, (string) $request->validated('section'), (string) $request->validated('effective_on'), trim((string) $request->validated('reason')), (int) $request->user()?->getAuthIdentifier());

        return $students->show($request, $found->ulid, $files);
    }

    private function find(string $ulid): Student
    {
        return Student::query()->where('ulid', $ulid)->firstOrFail();
    }
}
