<?php

namespace App\Modules\Fees\Http\Requests;

use App\Modules\Fees\Enums\PaymentMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A payment taken at the counter (decision 120). The amounts are decimal strings; `Payments` checks them. */
class CollectPaymentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'students' => ['required', 'array', 'min:1', 'max:10'],
            'students.*' => ['required', 'string', 'size:26', 'distinct'],
            'entity' => ['required', 'string', 'size:26'],
            'amount' => ['required', 'string', 'max:20'],
            'mode' => ['required', Rule::enum(PaymentMode::class)],
            'bank_account' => ['nullable', 'string', 'size:26'],
            'reference' => ['nullable', 'string', 'max:60'],
            // A cheque or draft: the bank it is drawn on and the date on it (decision 122).
            'cheque_bank' => ['nullable', 'required_if:mode,cheque,dd', 'string', 'max:100'],
            'cheque_date' => ['nullable', 'date_format:Y-m-d'],
            'payer' => ['nullable', 'string', 'size:26'],
            'remarks' => ['nullable', 'string', 'max:300'],
            'allocate' => ['nullable', 'array', 'max:200'],
            'allocate.*.due' => ['required', 'string', 'size:26'],
            'allocate.*.amount' => ['required', 'string', 'max:20'],
            'key' => ['required', 'string', 'min:10', 'max:80'],
            'language' => ['nullable', Rule::in(['en', 'ta', 'hi'])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['cheque_bank.required_if' => __('fees.cheque.bank_needed')];
    }
}
