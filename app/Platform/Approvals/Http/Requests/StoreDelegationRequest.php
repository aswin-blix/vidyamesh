<?php

namespace App\Platform\Approvals\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDelegationRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // A staff membership at this school, as the members list gives it.
            'delegate' => ['required', 'string', 'size:26'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before_or_equal:'.now('Asia/Kolkata')->addYear()->toDateString()],
            'reason' => ['nullable', 'string', 'max:200'],
        ];
    }
}
