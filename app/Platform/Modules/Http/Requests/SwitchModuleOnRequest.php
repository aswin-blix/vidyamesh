<?php

namespace App\Platform\Modules\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** `with_requirements`: the person agreed to switch on what the module needs too (decision 80). */
class SwitchModuleOnRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['with_requirements' => ['sometimes', 'boolean']];
    }
}
