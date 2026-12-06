<?php

namespace App\Modules\SchoolSetup\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The weekly offs of a year (decision 89): weekdays 1 (Monday) to 7 (Sunday), and Saturdays of a month 1 to 5. */
class SaveWeeklyOffsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'days' => ['present', 'array', 'max:6'],
            'days.*' => ['integer', 'between:1,7', 'distinct'],
            'saturdays' => ['present', 'array'],
            'saturdays.*' => ['integer', 'between:1,5', 'distinct'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['days.max' => __('school_setup.calendar.no_working_day')];
    }
}
