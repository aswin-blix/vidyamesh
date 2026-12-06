<?php

namespace App\Modules\SchoolSetup\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Adding one or more sections of a class to a year, such as A, B and C (decision 85). */
class AddSectionsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'school_class_id' => ['required', 'string', 'ulid'],
            'names' => ['required', 'array', 'min:1', 'max:26'],
            'names.*' => ['required', 'string', 'max:20', 'distinct:ignore_case'],
            ...SectionRules::shared(),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['names.*.distinct' => __('school_setup.sections.name_repeated')];
    }

    protected function prepareForValidation(): void
    {
        $names = $this->input('names');
        // "A, B, C" as typed, or a list.
        if (is_string($names)) {
            $names = explode(',', $names);
        }
        $this->merge([
            'names' => is_array($names) ? array_values(array_filter(array_map(fn ($n) => is_string($n) ? trim($n) : $n, $names), fn ($n) => $n !== '' && $n !== null)) : $names,
            ...SectionRules::clean($this),
        ]);
    }
}
