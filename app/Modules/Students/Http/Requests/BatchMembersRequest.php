<?php

namespace App\Modules\Students\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Students to add to a batch (decision 92), by enrollment public ID. */
class BatchMembersRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'students' => ['required', 'array', 'min:1', 'max:200'],
            'students.*' => ['string', 'ulid', 'distinct'],
        ];
    }
}
