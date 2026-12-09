<?php

namespace App\Modules\Fees\Http\Requests;

use App\Modules\Fees\Gateway\Gateways;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Connecting a legal entity's merchant account (decision 124): the provider's keys, the bank account it settles into, and the person's password again. */
class ConnectGatewayRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'entity' => ['required', 'string', 'max:26'],
            'provider' => ['required', Rule::in(Gateways::providers())],
            'key_id' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_]+$/'],
            'key_secret' => ['required', 'string', 'max:200'],
            'webhook_secret' => ['required', 'string', 'min:8', 'max:200'],
            'settlement_bank_account' => ['required', 'string', 'max:26'],
            'password' => ['required', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['key_id.regex' => __('fees.gateway.key_id_invalid'), 'webhook_secret.min' => __('fees.gateway.webhook_secret_short')];
    }
}
