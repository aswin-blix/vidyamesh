<?php

namespace App\Modules\Fees\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Opening the fee counter with the cash in the drawer (decision 120). */
class OpenCounterRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['opening_cash' => ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['opening_cash.regex' => __('fees.counter.opening_cash_invalid')];
    }
}
