<?php

namespace App\Platform\Sequences\Http\Requests;

use App\Platform\Sequences\Enums\ResetRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSeriesRequest extends FormRequest
{
    /** Letters, digits, / - _ . and spaces, with {period} and {year} anywhere. */
    public const AFFIX = '/^(?:[A-Za-z0-9\/\-_. ]|\{period\}|\{year\})*$/';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'prefix' => ['present', 'nullable', 'string', 'max:40', 'regex:'.self::AFFIX],
            'suffix' => ['present', 'nullable', 'string', 'max:40', 'regex:'.self::AFFIX],
            'padding' => ['required', 'integer', 'between:1,12'],
            'reset_rule' => ['required', Rule::enum(ResetRule::class)],
            'next_value' => ['sometimes', 'integer', 'min:1', 'max:999999999999'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'prefix.regex' => __('sequences.affix_invalid'),
            'suffix.regex' => __('sequences.affix_invalid'),
        ];
    }
}
