<?php

namespace App\Platform\Tenancy\Queue;

use App\Platform\Tenancy\Enums\OrganizationStatus;
use App\Platform\Tenancy\Enums\SchoolStatus;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Closure;

/**
 * How scheduled work reaches tenants. A scheduled command never does tenant
 * work itself: it calls this, which runs the callback once per active school,
 * inside that school's context. A job dispatched in the callback carries the
 * school with it.
 *
 * Reads the list of schools through the platform connection (decision 32).
 */
final class SchoolFanOut
{
    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * @param  Closure(TenantContext): void  $callback
     * @return int the number of schools visited
     */
    public function eachActiveSchool(Closure $callback): int
    {
        $count = 0;

        School::on('platform')
            ->where('status', SchoolStatus::Active->value)
            ->whereIn('organization_id', function ($query): void {
                $query->select('id')->from('organizations')
                    ->whereIn('status', [OrganizationStatus::Active->value, OrganizationStatus::Grace->value]);
            })
            ->select(['id', 'organization_id'])
            ->orderBy('id')
            ->lazyById(500)
            ->each(function (School $school) use ($callback, &$count): void {
                $context = TenantContext::school($school->organization_id, $school->id);
                $this->tenancy->run($context, fn () => $callback($context));
                $count++;
            });

        return $count;
    }
}
