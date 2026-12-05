<?php

namespace App\Platform\Modules\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Switching a module off needs a reason, kept with the period it was on (decision 80). */
class SwitchModuleOffRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:500']];
    }
}
