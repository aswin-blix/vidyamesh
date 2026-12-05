<?php

namespace App\Platform\Console\Http\Requests;

use App\Platform\Tenancy\Enums\OrganizationType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** An organization's details, and on creation its address and first school. */
class SaveOrganizationRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::enum(OrganizationType::class)],
            'billing_name' => ['nullable', 'string', 'max:150'],
            'billing_gstin' => ['nullable', 'string', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'],
            'billing_address' => ['nullable', 'string', 'max:500'],
            ...($creating ? [
                'slug' => ['required', 'string', 'max:50'],
                // Every organization starts on a trial of a plan (decision 73).
                'plan' => ['required', 'string', 'size:26'],
                'school' => ['required', 'array'],
                ...SaveSchoolRequest::schoolRules('school.', true),
            ] : []),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['billing_gstin.regex' => __('console.gstin_invalid'), 'school.udise_code.regex' => __('console.udise_invalid')];
    }
}
