<?php

namespace App\Platform\Console\Http\Requests;

use App\Platform\Console\SignUps\Enums\Board;
use App\Platform\Tenancy\Enums\OrganizationType;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The public sign-up form: a new sign-up (with the email) or a change to one (decision 74). */
class SignUpDetailsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'slug' => strtolower(trim((string) $this->input('slug'))),
            'contact_mobile' => Phone::normalize((string) $this->input('contact_mobile')) ?? $this->input('contact_mobile'),
            'udise_code' => $this->input('udise_code') === '' ? null : $this->input('udise_code'),
            'affiliation_no' => $this->input('affiliation_no') === '' ? null : $this->input('affiliation_no'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'organization_name' => ['required', 'string', 'max:150'],
            'organization_type' => ['required', Rule::enum(OrganizationType::class)],
            'school_name' => ['required', 'string', 'max:150'],
            'board' => ['required', Rule::enum(Board::class)],
            'affiliation_no' => ['nullable', 'string', 'max:30'],
            'udise_code' => ['nullable', 'string', 'regex:/^[0-9]{11}$/'],
            'address' => ['required', 'string', 'max:300'],
            'city' => ['required', 'string', 'max:80'],
            'state' => ['required', 'string', 'max:40'],
            'pin_code' => ['required', 'string', 'regex:/^[1-9][0-9]{5}$/'],
            'slug' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/'],
            'contact_name' => ['required', 'string', 'max:100'],
            'contact_designation' => ['required', 'string', 'max:80'],
            'contact_mobile' => ['required', 'string', 'regex:/^\+91[6-9][0-9]{9}$/'],
            'locale' => ['nullable', Rule::in(['en', 'ta', 'hi'])],
            'plan' => ['nullable', 'string', 'size:26'],
            ...($creating ? [
                'contact_email' => ['required', 'email:rfc', 'max:150'],
                // Left empty by people; filled in by bots that fill in every field.
                'website' => ['prohibited'],
            ] : []),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'udise_code.regex' => __('console.udise_invalid'),
            'pin_code.regex' => __('signups.pin_invalid'),
            'contact_mobile.regex' => __('signups.mobile_invalid'),
            'slug.regex' => __('console.slug_invalid'),
        ];
    }
}
