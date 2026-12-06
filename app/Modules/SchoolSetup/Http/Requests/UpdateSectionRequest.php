<?php

namespace App\Modules\SchoolSetup\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Changing a section. Its year and class stay; for another class, add a section there (decision 85). */
class UpdateSectionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:20'], ...SectionRules::shared()];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'), ...SectionRules::clean($this)]);
    }
}
