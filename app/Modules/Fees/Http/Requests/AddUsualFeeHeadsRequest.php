<?php

namespace App\Modules\Fees\Http\Requests;

use App\Modules\Fees\Support\UsualFeeHeads;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The usual fee heads ticked, and the entity and bank account they are for (decision 111). */
class AddUsualFeeHeadsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'legal_entity' => ['required', 'string', 'size:26'],
            'bank_account' => ['required', 'string', 'size:26'],
            'keys' => ['required', 'array', 'min:1'],
            'keys.*' => ['string', Rule::in(array_keys(UsualFeeHeads::all()))],
        ];
    }
}
