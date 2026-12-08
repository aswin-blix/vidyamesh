<?php

namespace App\Modules\Fees\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A deposited cheque cleared or bounced on a day (decision 122). A bounce needs the bank's reason
 * and may change the bounce charge: an amount in rupees, "0" for none, empty for the school's.
 */
class SettleChequeRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $bounce = $this->route()?->getName() === 'fees.cheques.bounce';

        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'reason' => $bounce ? ['required', 'string', 'min:3', 'max:200'] : ['prohibited'],
            'charge' => $bounce ? ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'] : ['prohibited'],
        ];
    }
}
