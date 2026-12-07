<?php

namespace App\Modules\Staff\Http\Requests;

use App\Modules\Staff\Enums\QualificationKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A qualification: a degree, a teaching eligibility, or a training with its hours (decision 101). */
class QualificationRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(QualificationKind::class)],
            'title' => ['required', 'string', 'max:120'],
            'institution' => ['nullable', 'string', 'max:150'],
            'year' => ['nullable', 'integer', 'between:1950,'.((int) date('Y') + 1)],
            'hours' => ['nullable', 'numeric', 'min:0.5', 'max:999', 'required_if:kind,training'],
            'file' => ['nullable', 'string', 'ulid'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $this->only(['title', 'institution', 'year', 'hours', 'file'])));
    }
}
