<?php

namespace App\Platform\Console\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AddDomainRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['host' => ['required', 'string', 'max:253']];
    }
}
