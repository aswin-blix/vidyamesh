<?php

namespace App\Platform\Console\Actions;

use App\Platform\Tenancy\DomainResolver;
use App\Platform\Tenancy\Enums\DomainKind;
use App\Platform\Tenancy\Models\Domain;
use App\Platform\Tenancy\Models\Organization;

/**
 * Gives an organization with several campuses its own address, which opens the
 * organization-wide view. An organization with one school needs only the school's address.
 */
class AddOrganizationHost
{
    public function __construct(private readonly DomainResolver $resolver) {}

    public function handle(Organization $organization): Domain
    {
        $host = $organization->slug.'.'.config('tenancy.base_domain');

        $domain = Domain::on('platform')->create([
            'host' => $host,
            'organization_id' => $organization->id,
            'school_id' => null,
            'kind' => DomainKind::Subdomain,
            'is_primary' => true,
            'verified_at' => now(),
        ]);

        $this->resolver->forget($host);

        return $domain;
    }
}
