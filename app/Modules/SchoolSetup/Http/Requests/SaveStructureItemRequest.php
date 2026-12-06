<?php

namespace App\Modules\SchoolSetup\Http\Requests;

use App\Modules\SchoolSetup\Structure\StructureLists;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Adding or changing an item of a structure list (decision 85). The rules are the list's own;
 * uniqueness among the items not archived is checked in SaveStructureItem.
 */
class SaveStructureItemRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return StructureLists::get((string) $this->route('list'))->rules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'ends_at.after' => __('school_setup.structure.shift_ends_before_start'),
            'attendance_cutoff_at.after_or_equal' => __('school_setup.structure.cutoff_outside_shift'),
            'attendance_cutoff_at.before_or_equal' => __('school_setup.structure.cutoff_outside_shift'),
            'colour.regex' => __('school_setup.structure.colour_invalid'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(array_map(
            fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v,
            $this->only(array_keys($this->rules())),
        ));
    }
}
