<?php

namespace App\Modules\Fees\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Counter cash taken to the bank (decision 123): the bank account, the day, the amount, the slip's number and, if taken, its photo. */
class RecordCashDepositRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'bank_account' => ['required', 'string', 'max:26'],
            'date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'slip_no' => ['required', 'string', 'max:40'],
            'slip' => ['nullable', 'string', 'max:26'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ];
    }
}
