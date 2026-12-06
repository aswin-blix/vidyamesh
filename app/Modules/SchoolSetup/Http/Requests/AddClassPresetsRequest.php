<?php

namespace App\Modules\SchoolSetup\Http\Requests;

use App\Modules\SchoolSetup\Structure\ClassPresets;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Adding the usual classes from the first to the last chosen (decision 85). */
class AddClassPresetsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from' => ['required', 'string', Rule::in(ClassPresets::codes())],
            'to' => ['required', 'string', Rule::in(ClassPresets::codes())],
        ];
    }
}
