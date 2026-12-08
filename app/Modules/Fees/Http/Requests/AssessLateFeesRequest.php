<?php

namespace App\Modules\Fees\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Charges the late fees of a year's overdue installments (decision 117). */
class AssessLateFeesRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['year' => ['required', 'string', 'size:26']];
    }
}
