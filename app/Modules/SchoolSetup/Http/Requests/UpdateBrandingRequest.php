<?php

namespace App\Modules\SchoolSetup\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBrandingRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'logo' => ['nullable', 'string', 'size:26'],
            'letterhead' => ['nullable', 'string', 'size:26'],
            'signature' => ['nullable', 'string', 'size:26'],
            'stamp' => ['nullable', 'string', 'size:26'],
            'accent' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ];
    }
}
