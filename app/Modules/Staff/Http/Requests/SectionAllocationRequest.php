<?php

namespace App\Modules\Staff\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A section's class teacher and the teachers of its subjects (decision 102): public IDs, or null
 * for nobody. `class_teacher` left out keeps the one there; subjects left out keep theirs.
 */
class SectionAllocationRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'class_teacher' => ['sometimes', 'nullable', 'string', 'ulid'],
            'subjects' => ['sometimes', 'array'],
            'subjects.*' => ['nullable', 'string', 'ulid'],
        ];
    }
}
