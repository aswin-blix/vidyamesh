<?php

namespace App\Platform\Approvals\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Approve or withdraw: a comment is optional. Rejecting needs one (RejectRequest). */
class DecideRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['comment' => ['nullable', 'string', 'max:1000']];
    }
}
