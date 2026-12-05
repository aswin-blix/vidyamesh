<?php

namespace App\Platform\Console\Actions;

use App\Platform\Tenancy\DomainResolver;
use App\Platform\Tenancy\Enums\OrganizationStatus;
use App\Platform\Tenancy\Models\Organization;

/** Moves an organization through its lifecycle. Takes effect on the next request. */
class ChangeOrganizationStatus
{
    public function __construct(private readonly DomainResolver $resolver) {}

    public function handle(Organization $organization, OrganizationStatus $status): Organization
    {
        $organization = Organization::on('platform')->findOrFail($organization->id);
        $organization->forceFill(['status' => $status])->save();

        $this->resolver->forgetOrganization($organization->id);

        return $organization;
    }
}
