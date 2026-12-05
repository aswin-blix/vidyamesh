<?php

namespace App\Platform\Messaging\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveMessageTemplateRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'subject' => ['nullable', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:2000'],
            'dlt_template_id' => ['nullable', 'string', 'regex:/^[0-9]{10,30}$/'],
            'whatsapp_template_name' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9_]+$/'],
            'provider_status' => ['nullable', 'in:draft,submitted,approved,rejected'],
        ];
    }
}
