<?php

namespace App\Modules\Books\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** An account of the chart (decision 110): its code, name and group; on change, whether it is active. */
class SaveAccountRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'code' => ['required', 'string', 'max:10', 'regex:/^[0-9A-Za-z.\-]+$/'],
            'name' => ['required', 'string', 'max:120'],
            'parent' => [$creating ? 'required' : 'nullable', 'string', 'size:26'],
            'is_group' => ['sometimes', 'boolean'],
            'is_active' => [$creating ? 'sometimes' : 'required', 'boolean'],
        ];
    }
}
