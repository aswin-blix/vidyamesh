<?php

namespace App\Platform\Identity\Http\Resources;

use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Models\Membership;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\System\Features;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Everything the screen needs about the signed-in person: who they are, where
 * they may go, where they are now, and what they may do there.
 *
 * @property User $resource
 */
class MeResource extends JsonResource
{
    /**
     * @param  Collection<int, Membership>  $memberships
     * @param  array{permissions: list<string>, two_factor: bool}  $access  what the active membership allows here
     */
    public function __construct(
        User $user,
        private readonly Collection $memberships,
        private readonly ?Membership $active,
        private readonly array $access = ['permissions' => [], 'two_factor' => false],
    ) {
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
            // What the screen may show here. Hiding a button is a convenience; the server still decides.
            'permissions' => $this->access['permissions'],
            'two_factor_required' => $this->active?->member_type === MemberType::Platform || $this->access['two_factor'],
            // Features still being built are off, and the screen hides them (decision 52).
            'features' => Features::all(),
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
