<?php

namespace App\Modules\SchoolSetup\Http\Requests;

use App\Platform\Tenancy\Enums\Board;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSchoolProfileRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'name_local' => ['nullable', 'string', 'max:150'],
            'board' => ['nullable', Rule::enum(Board::class)],
            'institution_type' => ['nullable', 'string', 'max:30'],
            'medium' => ['nullable', 'string', 'max:30'],
            'affiliation_no' => ['nullable', 'string', 'max:30'],
            'udise_code' => ['nullable', 'digits:11'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', Rule::exists('states', 'gst_code')],
            'pin_code' => ['nullable', 'digits:6', 'not_regex:/^0/'],
            'phone' => ['nullable', 'string', 'max:15', 'regex:/^\+?[0-9 \-]{6,15}$/'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(collect($this->only(['name', 'name_local', 'institution_type', 'medium', 'affiliation_no', 'udise_code', 'address', 'city', 'pin_code', 'phone', 'email']))
            ->map(fn ($value) => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value)->all());
    }
}
