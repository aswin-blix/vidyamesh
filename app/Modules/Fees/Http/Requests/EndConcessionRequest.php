<?php

namespace App\Modules\Fees\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Stops an approved concession after a day, for a reason (decision 114). */
class EndConcessionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['ended_on' => ['required', 'date_format:Y-m-d'], 'reason' => ['required', 'string', 'max:500']];
    }
}
