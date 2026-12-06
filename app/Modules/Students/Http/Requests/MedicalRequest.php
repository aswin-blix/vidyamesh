<?php

namespace App\Modules\Students\Http\Requests;

use App\Modules\Students\Models\StudentMedical;
use Illuminate\Foundation\Http\FormRequest;

/** A student's medical details (decision 95): free text, each at most 1,000 characters. */
class MedicalRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_fill_keys(StudentMedical::FIELDS, ['nullable', 'string', 'max:1000']);
    }
}
