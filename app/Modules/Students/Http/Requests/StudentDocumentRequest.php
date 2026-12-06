<?php

namespace App\Modules\Students\Http\Requests;

use App\Modules\Students\Enums\DocumentKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A copy of one of the student's certificates (decision 95); the file is uploaded first. */
class StudentDocumentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(DocumentKind::class)],
            'title' => ['nullable', 'string', 'max:100', 'required_if:kind,other'],
            'number' => ['nullable', 'string', 'max:50'],
            'file' => ['required', 'string', 'ulid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['title.required_if' => __('students.documents.title_needed')];
    }
}
