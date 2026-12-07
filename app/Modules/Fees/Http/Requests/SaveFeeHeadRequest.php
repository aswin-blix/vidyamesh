<?php

namespace App\Modules\Fees\Http\Requests;

use App\Modules\Fees\Enums\FeeHeadKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A fee head (decision 111): what it is, whom it is for, where it settles and is posted. */
class SaveFeeHeadRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'name_local' => ['nullable', 'string', 'max:80'],
            'code' => ['nullable', 'string', 'max:12', 'regex:/^[0-9A-Za-z\-]+$/'],
            'group' => ['nullable', 'string', 'size:26'],
            'kind' => ['required', Rule::enum(FeeHeadKind::class)],
            'legal_entity' => ['required', 'string', 'size:26'],
            'bank_account' => ['required', 'string', 'size:26'],
            'account' => ['required', 'string', 'size:26'],
            'gst_rate' => ['nullable', Rule::in(['0', '5', '12', '18', '0.00', '5.00', '12.00', '18.00'])],
            'is_optional' => ['sometimes', 'boolean'],
            'is_pro_rated' => ['sometimes', 'boolean'],
            'allocation_priority' => ['nullable', 'integer', 'min:1', 'max:999'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['gst_rate.in' => __('fees.gst_rate_invalid')];
    }
}
