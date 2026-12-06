<?php

namespace App\Modules\Guardians\Http\Requests;

use App\Modules\Guardians\Support\MobileNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** An authorized pickup person (decision 95); the photo is uploaded first. */
class PickupPersonRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'relation' => ['required', 'string', 'max:50'],
            'mobile' => ['nullable', 'string', 'max:20', function (string $attribute, mixed $value, Closure $fail) {
                if ($value !== null && MobileNumber::normalize((string) $value) === null) {
                    $fail(__('guardians.mobile_invalid'));
                }
            }],
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'photo' => ['nullable', 'string', 'ulid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['valid_until.after_or_equal' => __('guardians.pickup.past_date')];
    }
}
