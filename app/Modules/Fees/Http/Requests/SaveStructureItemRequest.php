<?php

namespace App\Modules\Fees\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** One installment of a draft structure (decision 112). */
class SaveStructureItemRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:40'],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            'due_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:period_end'],
            'amount' => ['required', 'string', 'regex:/^\d{1,8}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'amount.regex' => __('fees.amount_invalid'), 'amount.not_regex' => __('fees.amount_invalid'),
            'period_end.after_or_equal' => __('fees.period_end_before_start'), 'due_on.before_or_equal' => __('fees.due_after_period'),
        ];
    }
}
