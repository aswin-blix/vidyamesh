<?php

namespace App\Modules\Students\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Withdrawing a student or striking them off: from which date, and why (decision 106). */
class LeaveRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['withdrawn', 'struck_off'])],
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:300'],
        ];
    }
}
