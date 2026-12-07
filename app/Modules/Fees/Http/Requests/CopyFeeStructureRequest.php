<?php

namespace App\Modules\Fees\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A copy of a structure (to a year) or a revision of an approved one: the new draft's name (decision 112). */
class CopyFeeStructureRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'academic_year' => [$this->routeIs('fees.structures.copy') ? 'required' : 'prohibited', 'string', 'size:26'],
            'name' => ['required', 'string', 'max:80'],
        ];
    }
}
