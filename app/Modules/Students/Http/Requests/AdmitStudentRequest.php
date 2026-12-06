<?php

namespace App\Modules\Students\Http\Requests;

/** Admitting a student into a section of an academic year (decision 90). */
class AdmitStudentRequest extends StudentRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...parent::rules(), 'section' => ['required', 'string', 'ulid']];
    }
}
