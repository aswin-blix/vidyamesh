<?php

namespace App\Modules\Books\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Why a month of the books is to be locked (decision 110). The Principal approves. */
class LockPeriodRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:300']];
    }
}
