<?php

namespace App\Modules\Students\Http\Requests;

use App\Modules\Students\Models\TransferCertificate;
use App\Platform\Documents\DocumentTypes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * What the office types on a transfer certificate (decision 107); the rest comes from the
 * records. The last day is typed only for a student still studying. Working days and days
 * present are typed until attendance is kept here.
 */
class PrepareTcRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'language' => ['required', Rule::in(DocumentTypes::LANGUAGES)],
            'last_attended_on' => ['nullable', 'date_format:Y-m-d'],
            'applied_on' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:300'],
            'going_to' => ['nullable', 'string', 'max:200'],
            'conduct' => ['required', 'string', 'max:100'],
            'promotion' => ['required', Rule::in(TransferCertificate::PROMOTION)],
            'working_days' => ['nullable', 'integer', 'min:1', 'max:366', 'required_with:days_present'],
            'days_present' => ['nullable', 'integer', 'min:0', 'lte:working_days'],
            'remarks' => ['nullable', 'string', 'max:300'],
        ];
    }
}
