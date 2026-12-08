<?php

namespace App\Modules\Fees\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Cheques in hand deposited into one bank account on a day (decision 122). */
class DepositChequesRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'cheques' => ['required', 'array', 'min:1', 'max:200'],
            'cheques.*' => ['required', 'string', 'size:26', 'distinct'],
            'bank_account' => ['required', 'string', 'size:26'],
            'date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
