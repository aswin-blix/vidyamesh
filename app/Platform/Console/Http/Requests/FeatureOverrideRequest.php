<?php

namespace App\Platform\Console\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A feature set differently from the plan (decision 73). `value` is true or false for a flag,
 * a whole number or null (no limit) for a limit; it is not sent when removing.
 */
class FeatureOverrideRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'feature' => ['required', 'string', 'max:60'],
            'school' => ['nullable', 'string', 'size:26'],
            ...($this->isMethod('delete') ? [] : ['value' => ['present', 'nullable', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! is_bool($value) && ! (is_int($value) && $value >= 0 && $value <= 1_000_000_000)) {
                    $fail(__('console.overrides.value_invalid'));
                }
            }]]),
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
