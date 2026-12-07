<?php

namespace App\Modules\Students\Http\Requests;

use App\Platform\Documents\DocumentTypes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The period a register is printed for, and its language (decision 109). */
class PrintRegisterRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d', 'after:1950-01-01'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'language' => ['required', Rule::in(DocumentTypes::LANGUAGES)],
        ];
    }
}
