<?php

namespace App\Modules\Guardians\Http\Requests;

/**
 * Adding a guardian to a student (decision 94): a guardian the organization already has, chosen
 * from the mobile number's matches (`guardian`), or a new one (`new`), and the link.
 */
class AddGuardianRequest extends LinkRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'guardian' => ['nullable', 'string', 'ulid', 'required_without:new'],
            'new' => ['nullable', 'array', 'required_without:guardian', 'prohibits:guardian'],
            ...($this->has('new') ? GuardianRequest::detailRules('new.') : []),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [...parent::messages(), 'new.address.state.exists' => __('guardians.state_unknown'), 'new.address.pin_code.regex' => __('guardians.pin_code')];
    }
}
