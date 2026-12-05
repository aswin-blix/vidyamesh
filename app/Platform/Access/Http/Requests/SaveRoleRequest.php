<?php

namespace App\Platform\Access\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveRoleRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['present', 'array', 'max:500'],
            'permissions.*' => ['string', 'max:100', 'distinct'],
            'requires_two_factor' => ['boolean'],
        ];
    }

    /** @return array{name: string, description: ?string, permissions: list<string>, requires_two_factor: bool} */
    public function role(): array
    {
        $description = $this->input('description');

        return [
            'name' => (string) $this->input('name'),
            'description' => is_string($description) && trim($description) !== '' ? trim($description) : null,
            'permissions' => array_values(array_map('strval', (array) $this->input('permissions', []))),
            'requires_two_factor' => $this->boolean('requires_two_factor'),
        ];
    }
}
