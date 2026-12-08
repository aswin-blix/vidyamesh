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
            'payer' => ['nullable', 'string', 'size:26'],
            'remarks' => ['nullable', 'string', 'max:300'],
            'allocate' => ['nullable', 'array', 'max:200'],
            'allocate.*.due' => ['required', 'string', 'size:26'],
            'allocate.*.amount' => ['required', 'string', 'max:20'],
            'key' => ['required', 'string', 'min:10', 'max:80'],
            'language' => ['nullable', Rule::in(['en', 'ta', 'hi'])],
        ];
    }
}
