<?php

namespace App\Modules\SchoolSetup\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The whole list of subjects a class (or one stream of it) takes in a year, in order
 * (decision 85). A subject left out is taken off the class.
 */
class SaveClassSubjectsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'school_class_id' => ['required', 'string', 'ulid'],
            'stream_id' => ['nullable', 'string', 'ulid'],
            'subjects' => ['present', 'array', 'max:40'],
            'subjects.*' => ['array:subject_id,elective_group,periods_per_week'],
            'subjects.*.subject_id' => ['required', 'string', 'ulid', 'distinct'],
            'subjects.*.elective_group' => ['nullable', 'string', 'max:50'],
            'subjects.*.periods_per_week' => ['nullable', 'integer', 'min:1', 'max:60'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['subjects.*.subject_id.distinct' => __('school_setup.subjects.repeated')];
    }

    protected function prepareForValidation(): void
    {
        if (is_array($this->input('subjects'))) {
            $this->merge(['subjects' => array_map(
                fn ($s) => is_array($s) ? array_map(fn ($v) => $v === '' ? null : $v, $s) : $s,
                array_values($this->input('subjects')),
            )]);
        }
        if ($this->input('stream_id') === '') {
            $this->merge(['stream_id' => null]);
        }
    }
}
