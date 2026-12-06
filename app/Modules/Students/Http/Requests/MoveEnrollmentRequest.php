<?php

namespace App\Modules\Students\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Moving a student to another section of the class (decision 92): from a date, for a reason. */
class MoveEnrollmentRequest extends FormRequest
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
