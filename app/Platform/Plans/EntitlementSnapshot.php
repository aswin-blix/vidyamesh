<?php

namespace App\Platform\Plans;

use App\Platform\Plans\Enums\FeatureKind;
use App\Platform\Plans\Models\FeatureOverride;
use App\Platform\Plans\Models\PlanFeature;
use App\Platform\Plans\Models\Subscription;

/**
 * What one organization's plan allows, with its overrides (decision 73). Built from rows the
 * caller loaded: the school app through the tenant connection (Entitlements), the console
 * through the platform connection.
 *
 * - A flag: the plan's value, replaced by an organization override, replaced by a school override.
 * - A limit: the plan's value, replaced by an organization override. Null means no limit.
 * - No subscription at all: not limited by a plan. Only code makes such an organization;
 *   the console creates every organization with a trial.
 */
final readonly class EntitlementSnapshot
{
    /**
     * @param  array<string, array{enabled: bool, limit: ?int}>  $plan  by feature key
     * @param  array<string, FeatureOverride>  $organization  organization-wide overrides by feature key
     * @param  array<int, array<string, FeatureOverride>>  $schools  school overrides by school ID, then feature key
     */
    private function __construct(
        public ?Subscription $subscription,
        private array $plan,
        private array $organization,
        private array $schools,
        private PlanFeatureRegistry $registry,
    ) {}

    /**
     * @param  iterable<PlanFeature>  $planFeatures  with `feature` loaded
     * @param  iterable<FeatureOverride>  $overrides  with `feature` loaded
     */
    public static function build(?Subscription $subscription, iterable $planFeatures, iterable $overrides, PlanFeatureRegistry $registry): self
    {
        $plan = [];
        foreach ($planFeatures as $row) {
            $plan[$row->feature->key] = ['enabled' => $row->enabled, 'limit' => $row->limit_value];
        }

        $organization = [];
        $schools = [];
        foreach ($overrides as $override) {
            if ($override->school_id === null) {
                $organization[$override->feature->key] = $override;
            } else {
                $schools[$override->school_id][$override->feature->key] = $override;
            }
        }

        return new self($subscription, $plan, $organization, $schools, $registry);
    }

    /** Whether a plan limits this organization at all. */
    public function managed(): bool
    {
        return $this->subscription !== null;
    }

    public function allows(string $feature, ?int $schoolId = null): bool
    {
        $this->expect($feature, FeatureKind::Flag);

        if (! $this->managed()) {
            return true;
        }

        $override = ($schoolId === null ? null : ($this->schools[$schoolId][$feature] ?? null)) ?? ($this->organization[$feature] ?? null);

        return $override === null ? (bool) $this->planValue($feature) : $override->enabled;
    }

    /** The organization's limit; null when there is none. */
    public function limit(string $feature): ?int
    {
        $this->expect($feature, FeatureKind::Limit);

        if (! $this->managed()) {
            return null;
        }

        $override = $this->organization[$feature] ?? null;

        return $override === null ? $this->planLimit($feature) : $override->limit_value;
    }

    /** The plan's own value: true or false for a flag, a number or null (no limit) for a limit. */
    public function planValue(string $feature): bool|int|null
    {
        $definition = $this->registry->get($feature);
        $row = $this->plan[$feature] ?? null;

        if ($row === null) {
            return $definition['default'];
        }

        return $definition['kind'] === FeatureKind::Flag ? $row['enabled'] : $row['limit'];
    }

    public function organizationOverride(string $feature): ?FeatureOverride
    {
        return $this->organization[$feature] ?? null;
    }

    /** @return array<int, FeatureOverride> by school ID */
    public function schoolOverrides(string $feature): array
    {
        $found = [];
        foreach ($this->schools as $schoolId => $overrides) {
            if (isset($overrides[$feature])) {
                $found[$schoolId] = $overrides[$feature];
            }
        }

        return $found;
    }

    private function planLimit(string $feature): ?int
    {
        $value = $this->planValue($feature);

        return is_int($value) ? $value : null;
    }

    private function expect(string $feature, FeatureKind $kind): void
    {
        if ($this->registry->get($feature)['kind'] !== $kind) {
            throw new \InvalidArgumentException("Plan feature [{$feature}] is not a {$kind->value}.");
        }
    }
}
