<?php

namespace App\Platform\Console\Actions;

use App\Platform\Tenancy\Enums\OrganizationStatus;
use App\Platform\Tenancy\Enums\OrganizationType;
use App\Platform\Tenancy\Enums\ScopeLevel;
use App\Platform\Tenancy\Exceptions\SlugNotAllowed;
use App\Platform\Tenancy\Models\AccessScope;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Support\SlugGuard;
use Illuminate\Support\Facades\DB;

/** Creates an organization, the scope its roles are held at, and its default roles. */
class ProvisionOrganization
{
    public function __construct(private readonly CopyRoleTemplates $roles) {}

    public function handle(
        string $name,
        string $slug,
        OrganizationType $type,
        OrganizationStatus $status = OrganizationStatus::Active,
    ): Organization {
        SlugGuard::check($slug);

        return DB::connection('platform')->transaction(function () use ($name, $slug, $type, $status): Organization {
            // Organization and school slugs share one namespace: both become hosts.
            if (Organization::on('platform')->where('slug', $slug)->exists()
                || School::on('platform')->where('slug', $slug)->exists()) {
                throw SlugNotAllowed::taken($slug);
            }

            $organization = (new Organization)->setConnection('platform');
            $organization->forceFill([
                'name' => $name,
                'slug' => $slug,
                'type' => $type,
                'status' => $status,
                'approved_at' => $status === OrganizationStatus::Pending ? null : now(),
            ])->save();

            $scope = AccessScope::on('platform')->create([
                'level' => ScopeLevel::Organization,
                'organization_id' => $organization->id,
            ]);
            $this->roles->handle($scope);

            return $organization;
        });
    }
}
