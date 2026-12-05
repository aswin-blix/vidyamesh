<?php

namespace App\Platform\Console\Http\Requests;

use App\Platform\Plans\Enums\BillingUnit;
use App\Platform\Plans\PlanFeatureRegistry;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A plan: its name and price, and what it includes (decision 73). Prices are decimal strings. */
class SavePlanRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            ...($creating ? ['code' => ['required', 'string', 'regex:/^[a-z0-9][a-z0-9_-]{1,39}$/', 'unique:plans,code']] : []),
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'billing_unit' => ['required', Rule::enum(BillingUnit::class)],
            'price' => ['required', 'string', 'regex:/^[0-9]{1,12}(\.[0-9]{1,2})?$/'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:365'],
            'is_sample' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'features' => ['present', 'array', function (string $attribute, mixed $value, Closure $fail): void {
                $unknown = array_diff(array_keys((array) $value), array_keys(app(PlanFeatureRegistry::class)->all()));
                if ($unknown !== []) {
                    $fail(__('console.plans.unknown_feature', ['features' => implode(', ', $unknown)]));
                }
            }],
            'features.*.enabled' => ['sometimes', 'boolean'],
            'features.*.limit' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'code.regex' => __('console.plans.code_invalid'),
            'price.regex' => __('console.plans.price_invalid'),
        ];
    }
}
