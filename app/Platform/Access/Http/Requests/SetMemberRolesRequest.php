<?php

namespace App\Platform\Access\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SetMemberRolesRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'roles' => ['present', 'array', 'max:50'],
            'roles.*' => ['string', 'size:26', 'distinct'],
        ];
    }

    /** @return list<string> */
    public function roleIds(): array
    {
        return array_values(array_map('strval', (array) $this->input('roles', [])));
    }
}
