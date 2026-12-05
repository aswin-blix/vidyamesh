<?php

namespace App\Platform\Access\Http\Resources;

use App\Platform\Access\Models\Role;
use App\Platform\Identity\Models\Membership;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Membership $resource */
class MemberResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $membership = $this->resource;

        return [
            'id' => $membership->ulid,
            'name' => $membership->user?->name,
            'type' => $membership->member_type->value,
            'status' => $membership->status->value,
            'roles' => $membership->roles->map(fn (Role $role) => ['id' => $role->ulid, 'name' => $role->name])->values()->all(),
        ];
    }
}
