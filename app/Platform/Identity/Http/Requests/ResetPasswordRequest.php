<?php

namespace App\Platform\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The strength rule needs the person, so it is applied in the controller once the token is checked. */
class ResetPasswordRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'max:200', 'confirmed'],
        ];
    }
}
