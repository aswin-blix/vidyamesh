<?php

namespace App\Modules\Fees\Http\Requests;

use App\Modules\Fees\Enums\AllocationOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A school's fee settings: the order in which payments settle dues (decision 118), and the fine
 * or charge head and amount charged when a cheque bounces, both or neither (decision 122).
 */
class SaveFeeSettingsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'allocation_order' => ['required', Rule::enum(AllocationOrder::class)],
            'bounce_fee_head' => ['nullable', 'string', 'size:26'],
            'bounce_charge' => ['nullable', 'required_with:bounce_fee_head', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
        ];
    }
}
