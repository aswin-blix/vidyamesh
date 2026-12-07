<?php

namespace App\Modules\Fees\Http\Requests;

use App\Modules\Fees\Enums\InstallmentSchedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A fee head added to a structure: its amount for the year and how it is split (decision 112). */
class AddStructureHeadRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'head' => ['required', 'string', 'size:26'],
            'amount' => ['required', 'string', 'regex:/^\d{1,8}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'schedule' => ['required', Rule::enum(InstallmentSchedule::class)],
            'due_day' => ['required', 'integer', 'min:1', 'max:28'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['amount.regex' => __('fees.amount_invalid'), 'amount.not_regex' => __('fees.amount_invalid')];
    }
}
