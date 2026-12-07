<?php

namespace App\Platform\Identity\Http\Resources;

use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Http\Controllers\SupportSessionController;
use App\Platform\Identity\Models\Membership;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Plans\Entitlements;
use App\Platform\Plans\FeatureRows;
use App\Platform\Search\Search;
use App\Platform\System\Features;
use App\Platform\Tenancy\Enums\OrganizationStatus;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Tenancy;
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
        $impersonation = SupportSessionController::describe($request);
        // A support session stays in its one membership (decision 76).
        $memberships = $impersonation === null ? $this->memberships : $this->memberships->filter(fn (Membership $m) => $m->id === $this->active?->id);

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
            // Features still being built, or not in the plan, are off, and the screen hides them (decisions 52, 73).
            'features' => Features::all(),
            // What the search box can find for this person here (decision 99); empty hides it.
            'search' => array_map(fn ($source) => $source->key, app(Search::class)->available($this->access['permissions'])),
            'workspace' => $this->workspace(),
            // Set while Vidyamesh support is signed in as this person: the banner shows it.
            'impersonation' => $impersonation,
            'memberships' => $memberships->map(fn (Membership $m) => [
                'id' => $m->ulid,
                'type' => $m->member_type->value,
                'organization' => $m->organization === null ? null : ['id' => $m->organization->ulid, 'name' => $m->organization->name],
                'school' => $m->school === null ? null : ['id' => $m->school->ulid, 'name' => $m->school->name, 'name_local' => $m->school->name_local],
                'host' => $directory->hostFor($m),
            ])->values()->all(),
        ];
    }

    /**
     * The workspace's state, for the notices at the top of the screen: read-only while suspended,
     * and the subscription for people who may see it (grace warning, decision 73).
     *
     * @return array{status: string, subscription: array<string, mixed>|null}|null
     */
    private function workspace(): ?array
    {
        $context = app(Tenancy::class)->current();

        if ($context === null || $context->isPlatform()) {
            return null;
        }

        $organization = Organization::query()->find($context->organizationId);
        $canSee = in_array('billing.subscription.view', $this->access['permissions'], true);

        return [
            'status' => $organization === null ? OrganizationStatus::Active->value : $organization->status->value,
            'subscription' => $canSee ? FeatureRows::subscription(app(Entitlements::class)->snapshot()->subscription) : null,
        ];
    }
}
