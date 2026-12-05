<?php

namespace App\Platform\Access\Http\Resources;

use App\Platform\Access\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Role $resource */
class RoleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $role = $this->resource;
        $user = $request->user();

        return [
            'id' => $role->ulid,
            'name' => $role->name,
            'description' => $role->description,
            'level' => $role->level->value,
            'default' => $role->isFromTemplate(),
            'requires_two_factor' => $role->requires_two_factor,
            'permissions' => $role->permissionNames(),
            'members' => $role->assignments_count,
            'can_edit' => $user?->can('update', $role) ?? false,
            'can_delete' => $user?->can('delete', $role) ?? false,
        ];
    }
}
