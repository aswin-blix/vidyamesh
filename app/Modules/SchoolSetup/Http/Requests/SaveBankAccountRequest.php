<?php

namespace App\Modules\SchoolSetup\Http\Requests;

use App\Modules\SchoolSetup\Enums\BankAccountType;
use App\Support\IndianIds;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Adding or changing a bank account (decision 79). The number is typed twice, and the
 * person's password is asked again. On a change, a missing number keeps the one saved.
 */
class SaveBankAccountRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $adding = $this->isMethod('post');

        return [
            'bank_name' => ['required', 'string', 'max:100'],
            'branch' => ['nullable', 'string', 'max:100'],
            'account_no' => [$adding ? 'required' : 'nullable', 'string', 'regex:/^[0-9]{9,18}$/', 'confirmed'],
            'ifsc' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! IndianIds::isIfsc($value)) {
                    $fail(__('school_setup.ifsc_invalid'));
                }
            }],
            'account_type' => ['required', Rule::enum(BankAccountType::class)],
            'is_active' => ['sometimes', 'boolean'],
            'password' => ['required', 'string', 'max:200'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'account_no.regex' => __('school_setup.account_no_invalid'),
            'account_no.confirmed' => __('school_setup.account_no_mismatch'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(collect($this->only(['bank_name', 'branch']))
            ->map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v)->all());
        $this->merge(collect($this->only(['account_no', 'account_no_confirmation']))
            ->map(fn ($v) => is_string($v) ? (preg_replace('/\s+/', '', $v) ?: null) : $v)->all());
        if (is_string($this->input('ifsc'))) {
            $this->merge(['ifsc' => IndianIds::clean($this->input('ifsc'))]);
        }
    }
}
