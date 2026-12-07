<?php

namespace App\Modules\Staff\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PAN and bank account of a member of staff (decision 101), with the password asked again. A PAN
 * or account number left out keeps the one saved; sent empty, it is cleared.
 */
class FinancialRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'max:200'],
            'pan' => ['sometimes', 'nullable', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'],
            'bank_account_no' => ['sometimes', 'nullable', 'regex:/^[0-9]{9,18}$/'],
            'bank_ifsc' => ['nullable', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
            'bank_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'pan.regex' => __('staff.financial.pan_invalid'),
            'bank_account_no.regex' => __('staff.financial.account_invalid'),
            'bank_ifsc.regex' => __('staff.financial.ifsc_invalid'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $clean = fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v;
        $merge = array_map($clean, $this->only(['bank_ifsc', 'bank_name']));
        if ($this->has('pan')) {
            $merge['pan'] = $clean($this->input('pan'));
        }
        foreach (['pan', 'bank_ifsc'] as $upper) {
            if (is_string($merge[$upper] ?? null)) {
                $merge[$upper] = strtoupper(preg_replace('/\s+/', '', $merge[$upper]) ?? '');
            }
        }
        if ($this->has('bank_account_no')) {
            $account = $this->input('bank_account_no');
            $merge['bank_account_no'] = is_string($account) && trim($account) !== '' ? preg_replace('/[\s\-]/', '', $account) : null;
        }
        $this->merge($merge);
    }
}
