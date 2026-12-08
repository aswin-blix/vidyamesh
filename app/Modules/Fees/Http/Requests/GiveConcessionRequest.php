<?php

namespace App\Modules\Fees\Http\Requests;

use App\Modules\Fees\Enums\ConcessionMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A concession asked for a student (decision 114). */
class GiveConcessionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', 'max:26'],
            'head' => ['nullable', 'string', 'max:26'],
            'mode' => ['required', Rule::enum(ConcessionMode::class)],
            'value' => ['required', 'string', 'regex:/^\d{1,8}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'value.regex' => __('fees.concession_value_invalid'), 'value.not_regex' => __('fees.concession_value_invalid'),
            'valid_to.after_or_equal' => __('fees.option_ends_before_start'),
        ];
    }
}
