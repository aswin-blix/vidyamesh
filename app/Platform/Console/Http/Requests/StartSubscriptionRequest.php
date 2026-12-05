<?php

namespace App\Platform\Console\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A trial, or a paid period ending on a date (decision 73). */
class StartSubscriptionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'plan' => ['required', 'string', 'size:26'],
            'mode' => ['required', 'in:trial,paid'],
            'ends_on' => ['required_if:mode,paid', 'nullable', 'date_format:Y-m-d'],
            'price' => ['nullable', 'string', 'regex:/^[0-9]{1,12}(\.[0-9]{1,2})?$/'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['price.regex' => __('console.plans.price_invalid')];
    }
}
