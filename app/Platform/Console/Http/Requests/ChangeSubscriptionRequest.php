<?php

namespace App\Platform\Console\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Another plan or price, or a longer trial; always with a reason (decision 73). */
class ChangeSubscriptionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'plan' => ['nullable', 'string', 'size:26'],
            'price' => ['nullable', 'string', 'regex:/^[0-9]{1,12}(\.[0-9]{1,2})?$/'],
            'trial_ends_on' => ['nullable', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['price.regex' => __('console.plans.price_invalid')];
    }
}
