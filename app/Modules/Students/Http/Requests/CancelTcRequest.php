<?php

namespace App\Modules\Students\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Why an issued TC is to be cancelled (decision 107). The Principal approves it. */
class CancelTcRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:300']];
    }
}
