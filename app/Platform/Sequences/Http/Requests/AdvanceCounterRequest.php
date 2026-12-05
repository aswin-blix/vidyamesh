<?php

namespace App\Platform\Sequences\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AdvanceCounterRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'next_value' => ['required', 'integer', 'min:1', 'max:999999999999'],
        ];
    }
}
