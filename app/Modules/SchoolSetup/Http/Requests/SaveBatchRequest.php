<?php

namespace App\Modules\SchoolSetup\Http\Requests;

use App\Modules\SchoolSetup\Enums\BatchKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Adding or changing a batch (decision 85). Its subject is checked in SaveBatches. */
class SaveBatchRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'kind' => ['required', Rule::enum(BatchKind::class)],
            'subject_id' => ['nullable', 'string', 'ulid'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $this->only(['name', 'kind', 'subject_id'])));
    }
}
