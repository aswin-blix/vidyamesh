<?php

namespace App\Modules\Fees\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A fee group's name and place in the list (decision 111). */
class SaveFeeGroupRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ];
    }
}
