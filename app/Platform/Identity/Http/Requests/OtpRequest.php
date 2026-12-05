<?php

namespace App\Platform\Identity\Http\Requests;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class OtpRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mobile' => ['required', 'string', 'max:20'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if (Phone::normalize((string) $this->input('mobile')) === null) {
                $v->errors()->add('mobile', __('auth.mobile_invalid'));
            }
        });
    }

    public function mobile(): string
    {
        return (string) Phone::normalize((string) $this->input('mobile'));
    }
}
