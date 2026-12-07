<?php

namespace App\Modules\Staff\Http\Requests;

use App\Modules\Staff\Enums\StaffDocumentKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A staff document with its file and, where it runs out, its expiry date (decision 101). */
class StaffDocumentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(StaffDocumentKind::class)],
            'title' => ['nullable', 'string', 'max:100', 'required_if:kind,other'],
            'number' => ['nullable', 'string', 'max:50'],
            'expires_on' => ['nullable', 'date_format:Y-m-d'],
            'file' => ['required', 'string', 'ulid'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $this->only(['title', 'number', 'expires_on'])));
    }
}
