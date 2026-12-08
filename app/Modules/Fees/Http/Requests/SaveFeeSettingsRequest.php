<?php

namespace App\Modules\Fees\Http\Requests;

use App\Modules\Fees\Enums\AllocationOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A school's fee settings (decision 118): the order in which payments settle dues. */
class SaveFeeSettingsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['allocation_order' => ['required', Rule::enum(AllocationOrder::class)]];
    }
}
