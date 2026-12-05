<?php

namespace App\Platform\Identity\Http\Requests;

class OtpVerifyRequest extends OtpRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
            ...DeviceFields::rules(),
        ];
    }
}
