<?php

namespace App\Modules\Guardians\Http\Requests;

use App\Modules\Guardians\Enums\GuardianLanguage;
use App\Modules\Guardians\Enums\IncomeBand;
use App\Modules\Guardians\Support\MobileNumber;
use App\Platform\Tenancy\Models\State;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A guardian's details (decision 94). Changing the mobile also needs `mobile_reason`. */
class GuardianRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return self::detailRules();
    }

    /**
     * The details' rules, under a prefix when they come inside another form.
     *
     * @return array<string, mixed>
     */
    public static function detailRules(string $prefix = ''): array
    {
        $mobile = function (string $attribute, mixed $value, Closure $fail) {
            if ($value !== null && MobileNumber::normalize((string) $value) === null) {
                $fail(__('guardians.mobile_invalid'));
            }
        };

        return [
            "{$prefix}full_name" => ['required', 'string', 'max:150'],
            "{$prefix}name_local" => ['nullable', 'string', 'max:150'],
            "{$prefix}mobile" => ['nullable', 'string', 'max:20', $mobile],
            "{$prefix}alt_mobile" => ['nullable', 'string', 'max:20', $mobile],
            "{$prefix}email" => ['nullable', 'email', 'max:150'],
            "{$prefix}occupation" => ['nullable', 'string', 'max:100'],
            "{$prefix}education" => ['nullable', 'string', 'max:100'],
            "{$prefix}income_band" => ['nullable', Rule::enum(IncomeBand::class)],
            "{$prefix}language" => ['required', Rule::enum(GuardianLanguage::class)],
            "{$prefix}address" => ['nullable', 'array'],
            "{$prefix}address.line" => ['nullable', 'string', 'max:200'],
            "{$prefix}address.city" => ['nullable', 'string', 'max:100'],
            "{$prefix}address.state" => ['nullable', 'string', Rule::exists(State::class, 'gst_code')],
            "{$prefix}address.pin_code" => ['nullable', 'regex:/^[1-9][0-9]{5}$/'],
            "{$prefix}mobile_reason" => ['nullable', 'string', 'max:300'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['address.state.exists' => __('guardians.state_unknown'), 'address.pin_code.regex' => __('guardians.pin_code')];
    }
}
