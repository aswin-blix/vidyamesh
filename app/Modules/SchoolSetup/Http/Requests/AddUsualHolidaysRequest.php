<?php

namespace App\Modules\SchoolSetup\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Adding the usual holidays of a year that the school ticked (decision 91). Keys not of that year are ignored. */
class AddUsualHolidaysRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'keys' => ['required', 'array', 'min:1'],
            'keys.*' => ['string', 'max:40'],
        ];
    }
}
