<?php

namespace App\Modules\Students\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The choices of a section's students at once (decision 92), by enrollment, then by group key. */
class SectionChoicesRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'choices' => ['required', 'array', 'max:200'],
            'choices.*' => ['array'],
            'choices.*.*' => ['nullable', 'string', 'ulid'],
        ];
    }
}
