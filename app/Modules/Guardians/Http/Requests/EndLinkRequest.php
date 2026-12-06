<?php

namespace App\Modules\Guardians\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Ending a guardian's link to a student, for a reason (decision 94). */
class EndLinkRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:300']];
    }
}
