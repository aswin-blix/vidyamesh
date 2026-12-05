<?php

namespace App\Platform\Documents\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A cancelled document says why, to anyone who checks it later. */
class CancelDocumentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:300']];
    }
}
