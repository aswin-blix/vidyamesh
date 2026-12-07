<?php

namespace App\Modules\Students\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Re-admitting a student into a section, from a date, for a reason (decision 106). */
class ReadmitRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'section' => ['required', 'string', 'ulid'],
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:300'],
        ];
    }
}
