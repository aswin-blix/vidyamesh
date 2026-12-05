<?php

namespace App\Platform\Audit\Http\Requests;

use App\Platform\Audit\AuditSubjects;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AuditLogIndexRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user' => ['nullable', 'string', 'size:26'],
            'event' => ['nullable', 'string', 'max:80', 'regex:/^[a-z_]+(\.[a-z_]+)*$/'],
            'subject_type' => ['nullable', 'string', Rule::in(AuditSubjects::types())],
            'subject' => ['nullable', 'string', 'size:26', 'required_with:subject_type'],
            // Calendar days in India.
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', Rule::in([25, 50, 100])],
        ];
    }
}
