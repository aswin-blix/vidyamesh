<?php

namespace App\Modules\SchoolSetup\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Copying another year's sections into this one (decision 85). */
class CopySectionsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['from' => ['required', 'string', 'ulid']];
    }
}
