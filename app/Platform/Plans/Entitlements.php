<?php

namespace App\Platform\Plans;

use App\Platform\Files\Enums\ScanStatus;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Plans\Enums\FeatureKind;
use App\Platform\Plans\Models\FeatureOverride;
use App\Platform\Plans\Models\PlanFeature;
use App\Platform\Plans\Models\Subscription;
use App\Platform\Tenancy\Enums\SchoolStatus;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;

/**
 * What the current organization's plan allows, read inside the tenant context (decision 73).
 * Resolve it once per piece of work: it loads the rows on first use and keeps them.
 */
final class Entitlements
{
    private ?EntitlementSnapshot $snapshot = null;

    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly PlanFeatureRegistry $registry,
    ) {}

    /** A flag for the current school (or, in organization scope, the organization). */
    public function allows(string $feature): bool
    {
        return $this->snapshot()->allows($feature, $this->tenancy->require()->schoolId);
    }

    /** The organization's limit; null when there is none. */
    public function limit(string $feature): ?int
    {
        return $this->snapshot()->limit($feature);
    }

    /**
     * Every flag, as the screen sees it in /me.
     *
     * @return array<string, bool>
     */
    public function flags(): array
    {
        $flags = [];
        foreach ($this->registry->all() as $key => $definition) {
            if ($definition['kind'] === FeatureKind::Flag) {
                $flags[$key] = $this->allows($key);
            }
        }

        return $flags;
    }

    /** Bytes of uploaded files across the whole organization, whichever school is asking. */
    public function organizationStorageBytes(): int
    {
        return (int) $this->inOrganization(fn () => StoredFile::query()
            ->whereNotNull('uploaded_at')
            ->where('scan_status', '<>', ScanStatus::Infected->value)
            ->sum('size_bytes'));
    }

    /**
     * How much of each limit the organization uses, in the limit's own unit.
     *
     * @return array<string, int|float>
     */
    public function usage(): array
    {
        $schools = (int) $this->inOrganization(fn () => School::query()->where('status', '<>', SchoolStatus::Closed->value)->count());

        return FeatureRows::usage($schools, $this->organizationStorageBytes());
    }

    /** @return array<int, string> school names by ID, across the organization */
    public function schoolNames(): array
    {
        /** @var array<int, string> */
        return $this->inOrganization(fn () => School::query()->pluck('name', 'id')->all());
    }

    /**
     * Totals that span the organization's schools are read in organization scope, which the
     * server enters for this one read; the organization comes from the current context.
     *
     * @template T
     *
     * @param  \Closure(): T  $read
     * @return T
     */
    private function inOrganization(\Closure $read): mixed
    {
        $context = $this->tenancy->require();

        return $this->tenancy->run(TenantContext::organization((int) $context->organizationId, $context->userId), $read);
    }

    public function snapshot(): EntitlementSnapshot
    {
        if ($this->snapshot !== null) {
            return $this->snapshot;
        }

        $this->tenancy->require();
        // The newest subscription is the current one when there is one; otherwise the last that ended.
        $subscription = Subscription::query()->with('plan')->orderByDesc('id')->first();
        $planFeatures = $subscription === null ? [] : PlanFeature::query()->with('feature')->where('plan_id', $subscription->plan_id)->get();
        $overrides = $subscription === null ? [] : FeatureOverride::query()->with('feature')->get();

        return $this->snapshot = EntitlementSnapshot::build($subscription, $planFeatures, $overrides, $this->registry);
    }
}
