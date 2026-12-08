<?php

namespace App\Modules\Fees\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A waiver or write-off asked for on a due (decision 117); each kind has its own permission. */
class AskWaiverRequest extends FormRequest
{
    public function authorize(): bool
    {
        $kind = $this->input('kind');

        return in_array($kind, ['waiver', 'write_off'], true) ? (bool) $this->user()?->can("fees.{$kind}.request") : true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'in:waiver,write_off'],
            'amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'reason' => ['required', 'string', 'max:300'],
        ];
    }
}
