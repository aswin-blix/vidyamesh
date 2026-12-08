<?php

namespace App\Modules\Fees\Http\Requests;

use App\Modules\Fees\Enums\LateFeeMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A late fee rule (decision 114); its year when it is added. */
class SaveLateFeeRuleRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $money = ['string', 'regex:/^\d{1,8}(\.\d{1,2})?$/'];

        return [
            'academic_year' => [$this->isMethod('post') ? 'required' : 'prohibited', 'string', 'max:26'],
            'name' => ['required', 'string', 'max:80'],
            'heads' => ['present', 'array'],
            'heads.*' => ['string', 'max:26'],
            'mode' => ['required', Rule::enum(LateFeeMode::class)],
            'amount' => ['nullable', ...$money],
            'slabs' => ['nullable', 'array', 'max:10'],
            'slabs.*.days' => ['required', 'integer', 'min:0', 'max:365'],
            'slabs.*.amount' => ['required', ...$money],
            'grace_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'cap_amount' => ['nullable', ...$money],
            'fine_head' => ['required', 'string', 'max:26'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['amount.regex' => __('fees.amount_invalid'), 'cap_amount.regex' => __('fees.amount_invalid'), 'slabs.*.amount.regex' => __('fees.amount_invalid')];
    }
}
