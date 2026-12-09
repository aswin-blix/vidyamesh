<?php

namespace App\Modules\Fees\Http\Requests;

use App\Modules\Fees\Counter\Counter;
use Illuminate\Foundation\Http\FormRequest;

/** Closing one's counter with the cash counted, in pieces of each note and coin, and a reason for a difference (decision 123). */
class CloseCounterRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = ['denominations' => ['present', 'array:'.implode(',', array_keys(Counter::DENOMINATIONS))], 'reason' => ['nullable', 'string', 'max:500']];
        foreach (array_keys(Counter::DENOMINATIONS) as $key) {
            $rules["denominations.{$key}"] = ['nullable', 'integer', 'min:0', 'max:100000'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $invalid = __('fees.closing.pieces_invalid');

        return ['denominations.*.integer' => $invalid, 'denominations.*.min' => $invalid, 'denominations.*.max' => $invalid];
    }
}
