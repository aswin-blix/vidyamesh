<?php

namespace App\Modules\Fees\Http\Requests;

use App\Modules\Fees\Enums\ConcessionKind;
use App\Modules\Fees\Enums\ConcessionMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A kind of concession and its usual amount (decision 114). */
class SaveConcessionTypeRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'kind' => ['required', Rule::enum(ConcessionKind::class)],
            'default_mode' => ['nullable', Rule::enum(ConcessionMode::class)],
            'default_value' => ['nullable', 'string', 'regex:/^\d{1,8}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['default_value.regex' => __('fees.concession_value_invalid'), 'default_value.not_regex' => __('fees.concession_value_invalid')];
    }
}
