<?php

namespace App\Modules\Fees\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A charge added to a student by hand (decision 117). */
class AddChargeRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'head' => ['required', 'string', 'size:26'],
            'label' => ['required', 'string', 'max:60'],
            'amount' => ['required', 'string', 'max:20'],
            'due_on' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:300'],
        ];
    }
}
