<?php

namespace App\Platform\Identity\Http\Resources;

use App\Platform\Identity\Models\Membership;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Store\UserDirectory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Everything the screen needs about the signed-in person: who they are, where
 * they may go, and where they are now. Permissions are added in M4.
 *
 * @property User $resource
 */
class MeResource extends JsonResource
{
    /** @param Collection<int, Membership> $memberships */
    public function __construct(User $user, private readonly Collection $memberships, private readonly ?Membership $active)
    {
        parent::__construct($user);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $directory = app(UserDirectory::class);

        return [
            'id' => $this->resource->ulid,
            'name' => $this->resource->name,
            'mobile' => $this->resource->mobile,
            'email' => $this->resource->email,
            'locale' => $this->resource->locale,
            'two_factor_enabled' => $this->resource->hasTwoFactor(),
            'has_password' => $this->resource->password !== null,
            'active_membership' => $this->active?->ulid,
            'memberships' => $this->memberships->map(fn (Membership $m) => [
                'id' => $m->ulid,
                'type' => $m->member_type->value,
                'organization' => $m->organization === null ? null : ['id' => $m->organization->ulid, 'name' => $m->organization->name],
                'school' => $m->school === null ? null : ['id' => $m->school->ulid, 'name' => $m->school->name, 'name_local' => $m->school->name_local],
                'host' => $directory->hostFor($m),
            ])->values()->all(),
        ];
    }
}
