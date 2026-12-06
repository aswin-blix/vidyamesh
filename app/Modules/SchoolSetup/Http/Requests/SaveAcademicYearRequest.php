<?php

namespace App\Modules\SchoolSetup\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Adding or changing an academic year with its terms (decision 81). Terms are sent whole:
 * a known term carries its `id`; one left out is removed. Without `terms`, they stay as they are.
 * The rules that need the other years (overlap, names, status) are in SaveAcademicYear.
 */
class SaveAcademicYearRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:20'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after:starts_on'],
            'terms' => ['sometimes', 'array', 'max:12'],
            'terms.*' => ['array:id,name,starts_on,ends_on'],
            'terms.*.id' => ['nullable', 'string', 'ulid'],
            'terms.*.name' => ['required', 'string', 'max:50', 'distinct:ignore_case'],
            'terms.*.starts_on' => ['required', 'date_format:Y-m-d'],
            'terms.*.ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:terms.*.starts_on'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'terms.*.name.distinct' => __('school_setup.term_name_repeated'),
            'terms.*.ends_on.after_or_equal' => __('school_setup.term_ends_before_start'),
            'ends_on.after' => __('school_setup.year_ends_before_start'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $trim = fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v;
        $this->merge(['name' => $trim($this->input('name'))]);
        if (is_array($this->input('terms'))) {
            $this->merge(['terms' => array_map(
                fn ($t) => is_array($t) ? [...$t, 'name' => $trim($t['name'] ?? null)] : $t,
                array_values($this->input('terms')),
            )]);
        }
    }
}
