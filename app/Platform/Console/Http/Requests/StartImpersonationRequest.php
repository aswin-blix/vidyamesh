<?php

namespace App\Platform\Console\Http\Requests;

use App\Platform\Identity\Store\Impersonations;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Signing in as a school user for support (decision 76). */
class StartImpersonationRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'school' => ['required', 'string', 'size:26'],
            'membership' => ['required', 'string', 'size:26'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'minutes' => ['required', 'integer', Rule::in(Impersonations::MINUTES)],
        ];
    }
}
