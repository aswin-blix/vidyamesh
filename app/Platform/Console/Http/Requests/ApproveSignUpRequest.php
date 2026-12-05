<?php

namespace App\Platform\Console\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Approving a sign-up: the plan for the trial and the two addresses, which staff may change. */
class ApproveSignUpRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'organization_slug' => strtolower(trim((string) $this->input('organization_slug'))),
            'school_slug' => strtolower(trim((string) $this->input('school_slug'))),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'plan' => ['required', 'string', 'size:26'],
            'organization_slug' => ['required', 'string', 'max:50'],
            'school_slug' => ['required', 'string', 'max:50'],
        ];
    }
}
