<?php

namespace Tests\Support;

use App\Platform\Console\Actions\AddOrganizationHost;
use App\Platform\Console\Actions\ProvisionOrganization;
use App\Platform\Console\Actions\ProvisionSchool;
use App\Platform\Console\Subscriptions\Plans;
use App\Platform\Console\Subscriptions\Subscriptions;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Models\Membership;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Plans\Enums\BillingUnit;
use App\Platform\Plans\Models\Plan;
use App\Platform\Plans\Models\Subscription;
use App\Platform\Tenancy\Enums\OrganizationType;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

trait TenancyHelpers
{
    protected function makeOrganization(string $slug, string $name = 'Sri Vidya Educational Trust'): Organization
    {
        return app(ProvisionOrganization::class)->handle($name, $slug, OrganizationType::Trust);
    }

    /**
     * A plan; features left out take their declared default.
     *
     * @param  array<string, array{enabled?: bool, limit?: ?int}>  $features
     */
    protected function makePlan(string $code = 'standard', array $features = [], string $price = '450.00', bool $active = true): Plan
    {
        return app(Plans::class)->save(null, [
            'code' => $code,
            'name' => ucfirst($code).' (sample)',
            'billing_unit' => BillingUnit::PerStudentYear,
            'price' => $price,
            'trial_days' => 30,
            'is_sample' => true,
            'is_active' => $active,
        ], $features);
    }

    /** A subscription in force: a trial, or paid until a date. */
    protected function subscribe(Organization $organization, Plan $plan, ?CarbonImmutable $paidUntil = null): Subscription
    {
        return app(Subscriptions::class)->start($organization, $plan, $paidUntil, null, 'Test');
    }

    protected function makeSchool(Organization $organization, string $slug, string $name = 'Sri Vidya Matriculation School'): School
    {
        return app(ProvisionSchool::class)->handle($organization, $name, $slug);
    }

    protected function makeUser(string $name, ?string $mobile = null, ?string $email = null, ?string $password = 'Correct-Horse-42'): User
    {
        return app(UserDirectory::class)->create($name, $mobile, $email, $password);
    }

    protected function grant(User $user, MemberType $type, ?Organization $organization = null, ?School $school = null): Membership
    {
        return app(UserDirectory::class)->grant($user, $type, $organization ?? ($school === null ? null : Organization::on('platform')->find($school->organization_id)), $school);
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
