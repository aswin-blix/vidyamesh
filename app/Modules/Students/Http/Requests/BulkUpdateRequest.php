<?php

namespace App\Modules\Students\Http\Requests;

use App\Modules\Students\Actions\BulkUpdateStudents;
use Illuminate\Foundation\Http\FormRequest;

/** One field set for several students of a year (decision 98). The value is checked in the action, by field. */
class BulkUpdateRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'year' => ['required', 'string', 'ulid'],
            'students' => ['required', 'array', 'min:1', 'max:'.BulkUpdateStudents::MAX],
            'students.*' => ['string', 'ulid', 'distinct'],
            'field' => ['required', 'string', 'max:60'],
            'value' => ['present'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['students.max' => __('students.bulk.too_many', ['max' => BulkUpdateStudents::MAX])];
    }
}
