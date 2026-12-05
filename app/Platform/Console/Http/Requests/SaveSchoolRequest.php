<?php

namespace App\Platform\Console\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A school's name and registration details. The school fills in the rest in its setup wizard. */
class SaveSchoolRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public static function schoolRules(string $prefix, bool $creating): array
    {
        return [
            "{$prefix}name" => ['required', 'string', 'max:150'],
            "{$prefix}name_local" => ['nullable', 'string', 'max:150'],
            "{$prefix}affiliation_no" => ['nullable', 'string', 'max:30'],
            "{$prefix}udise_code" => ['nullable', 'string', 'regex:/^[0-9]{11}$/'],
            ...($creating ? ["{$prefix}slug" => ['required', 'string', 'max:50']] : []),
        ];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return self::schoolRules('', $this->isMethod('post'));
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['udise_code.regex' => __('console.udise_invalid')];
    }
}
