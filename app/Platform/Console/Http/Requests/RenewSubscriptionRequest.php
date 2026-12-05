<?php

namespace App\Platform\Console\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Paid until a later date (decision 73). */
class RenewSubscriptionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'ends_on' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
