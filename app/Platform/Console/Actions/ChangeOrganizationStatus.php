<?php

namespace App\Platform\Console\Actions;

use App\Platform\Audit\AuditLogger;
use App\Platform\Tenancy\DomainResolver;
use App\Platform\Tenancy\Enums\OrganizationStatus;
use App\Platform\Tenancy\Models\Organization;

/** Moves an organization through its lifecycle. Takes effect on the next request; logged with its reason. */
class ChangeOrganizationStatus
{
    public function __construct(private readonly DomainResolver $resolver, private readonly AuditLogger $audit) {}

    public function handle(Organization $organization, OrganizationStatus $status, ?string $reason = null): Organization
    {
        $organization = Organization::on('platform')->findOrFail($organization->id);
        $old = $organization->status;

        $organization->forceFill([
            'status' => $status,
            'approved_at' => $organization->approved_at ?? ($status === OrganizationStatus::Pending ? null : now()),
        ])->save();

        $this->resolver->forgetOrganization($organization->id);

        if ($old !== $status) {
            $this->audit->record('organization.status_changed', $organization, ['status' => $old->value], ['status' => $status->value], $reason, label: $organization->name);
        }

        return $organization;
    }
}
