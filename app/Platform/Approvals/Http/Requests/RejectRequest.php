<?php

namespace App\Platform\Approvals\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The requester deserves a reason. */
class RejectRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['comment' => ['required', 'string', 'max:1000']];
    }
}
