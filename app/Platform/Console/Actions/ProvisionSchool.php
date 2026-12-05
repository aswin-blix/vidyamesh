<?php

namespace App\Platform\Console\Actions;

use App\Platform\Console\Implementation\ImplementationTracker;
use App\Platform\Tenancy\DomainResolver;
use App\Platform\Tenancy\Enums\DomainKind;
use App\Platform\Tenancy\Enums\SchoolStatus;
use App\Platform\Tenancy\Enums\ScopeLevel;
use App\Platform\Tenancy\Exceptions\SlugNotAllowed;
use App\Platform\Tenancy\Models\AccessScope;
use App\Platform\Tenancy\Models\Domain;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Support\SlugGuard;
use Illuminate\Support\Facades\DB;

/**
 * Creates a school, its role scope with the default roles, its address under the platform's domain,
 * and its implementation tracker (decision 75).
 */
class ProvisionSchool
{
    public function __construct(
        private readonly DomainResolver $resolver,
        private readonly CopyRoleTemplates $roles,
        private readonly ImplementationTracker $tracker,
    ) {}

    /** @param array<string, mixed> $details name_local, medium, address, and the other profile fields */
    public function handle(
        Organization $organization,
        string $name,
        string $slug,
        array $details = [],
        SchoolStatus $status = SchoolStatus::Active,
    ): School {
        SlugGuard::check($slug);

        $school = DB::connection('platform')->transaction(function () use ($organization, $name, $slug, $details, $status): School {
            if (Organization::on('platform')->where('slug', $slug)->whereKeyNot($organization->id)->exists()
                || School::on('platform')->where('slug', $slug)->exists()) {
                throw SlugNotAllowed::taken($slug);
            }

            $school = (new School)->setConnection('platform');
            $school->fill($details);
            $school->forceFill([
                'organization_id' => $organization->id,
                'name' => $name,
                'slug' => $slug,
                'status' => $status,
            ])->save();

            $scope = AccessScope::on('platform')->create([
                'level' => ScopeLevel::School,
                'organization_id' => $organization->id,
                'school_id' => $school->id,
            ]);
            $this->roles->handle($scope);

            Domain::on('platform')->create([
                'host' => $slug.'.'.config('tenancy.base_domain'),
                'organization_id' => $organization->id,
                'school_id' => $school->id,
                'kind' => DomainKind::Subdomain,
                'is_primary' => true,
                'verified_at' => now(),
            ]);

            $this->tracker->start($school);

            return $school;
        });

        $this->resolver->forget($slug.'.'.config('tenancy.base_domain'));

        return $school;
    }
}
