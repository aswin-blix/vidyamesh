<?php

namespace Tests\Support;

use App\Platform\Console\Actions\AddOrganizationHost;
use App\Platform\Console\Actions\ProvisionOrganization;
use App\Platform\Console\Actions\ProvisionSchool;
use App\Platform\Tenancy\Enums\OrganizationType;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Closure;
use Illuminate\Support\Facades\DB;

trait TenancyHelpers
{
    protected function makeOrganization(string $slug, string $name = 'Sri Vidya Educational Trust'): Organization
    {
        return app(ProvisionOrganization::class)->handle($name, $slug, OrganizationType::Trust);
    }

    protected function makeSchool(Organization $organization, string $slug, string $name = 'Sri Vidya Matriculation School'): School
    {
        return app(ProvisionSchool::class)->handle($organization, $name, $slug);
    }

    protected function addOrganizationHost(Organization $organization): void
    {
        app(AddOrganizationHost::class)->handle($organization);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    protected function inSchool(School $school, Closure $callback): mixed
    {
        return app(Tenancy::class)->run(TenantContext::school($school->organization_id, $school->id), $callback);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    protected function inOrganization(Organization $organization, Closure $callback): mixed
    {
        return app(Tenancy::class)->run(TenantContext::organization($organization->id), $callback);
    }

    protected function schoolHost(School $school): string
    {
        return $school->slug.'.'.config('tenancy.base_domain');
    }

    /**
     * The tenant settings as the database session currently holds them.
     * A setting that was never set and one that was cleared both read as ''.
     *
     * @return array{scope: string, organization_id: string, school_id: string, user_id: string}
     */
    protected function sessionSettings(): array
    {
        $row = DB::connection('tenant')->selectOne(
            "select coalesce(current_setting('app.scope', true), '') as scope, "
            ."coalesce(current_setting('app.organization_id', true), '') as organization_id, "
            ."coalesce(current_setting('app.school_id', true), '') as school_id, "
            ."coalesce(current_setting('app.user_id', true), '') as user_id"
        );

        return [
            'scope' => (string) $row->scope,
            'organization_id' => (string) $row->organization_id,
            'school_id' => (string) $row->school_id,
            'user_id' => (string) $row->user_id,
        ];
    }
}
