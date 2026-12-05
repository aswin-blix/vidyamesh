<?php

namespace App\Platform\Plans;

use App\Platform\Plans\Enums\FeatureKind;
use App\Platform\Plans\Models\FeatureOverride;
use App\Platform\Plans\Models\Subscription;

/** How plans, subscriptions and features are shown, the same in the console and the school app. */
final class FeatureRows
{
    /**
     * Usage in each limit's own unit: schools as a count, storage in gigabytes.
     *
     * @return array<string, int|float>
     */
    public static function usage(int $schools, int $storageBytes): array
    {
        return ['schools' => $schools, 'storage_gb' => round($storageBytes / 1024 ** 3, 2)];
    }

    /**
     * One row per declared feature: the plan's value, any overrides, the value in force, and use.
     *
     * @param  array<string, int|float>  $usage
     * @param  array<int, array{id: string, name: string}>  $schools  by internal school ID
     * @param  bool  $withOverrides  the console sees overrides and their reasons; the school app does not
     * @return list<array<string, mixed>>
     */
    public static function present(EntitlementSnapshot $snapshot, PlanFeatureRegistry $registry, array $usage, array $schools, bool $withOverrides): array
    {
        $rows = [];

        foreach ($registry->all() as $key => $definition) {
            $isFlag = $definition['kind'] === FeatureKind::Flag;
            $row = [
                'key' => $key,
                'module' => $definition['module'],
                'kind' => $definition['kind']->value,
                'plan' => $snapshot->planValue($key),
                'effective' => $isFlag ? $snapshot->allows($key) : $snapshot->limit($key),
                'used' => $usage[$key] ?? null,
            ];

            if ($isFlag) {
                // Schools whose value differs from the organization's.
                $row['schools'] = collect($schools)
                    ->map(fn (array $school, int $id) => ['id' => $school['id'], 'name' => $school['name'], 'effective' => $snapshot->allows($key, $id)])
                    ->filter(fn (array $school) => $school['effective'] !== $row['effective'])
                    ->values()->all();
            }

            if ($withOverrides) {
                $organization = $snapshot->organizationOverride($key);
                $row['override'] = $organization === null ? null : self::override($organization, $definition['kind']);
                $row['school_overrides'] = collect($snapshot->schoolOverrides($key))
                    ->filter(fn (FeatureOverride $override, int $id) => isset($schools[$id]))
                    ->map(fn (FeatureOverride $override, int $id) => ['school' => $schools[$id], ...self::override($override, $definition['kind'])])
                    ->values()->all();
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /** @return array<string, mixed>|null */
    public static function subscription(?Subscription $subscription): ?array
    {
        if ($subscription === null) {
            return null;
        }

        return [
            'id' => $subscription->ulid,
            'plan' => ['id' => $subscription->plan->ulid, 'code' => $subscription->plan->code, 'name' => $subscription->plan->name, 'is_sample' => $subscription->plan->is_sample],
            'status' => $subscription->status->value,
            'billing_unit' => $subscription->billing_unit->value,
            'price' => $subscription->price,
            'starts_on' => $subscription->starts_on->toDateString(),
            'ends_on' => $subscription->ends_on?->toDateString(),
            'trial_ends_on' => $subscription->trial_ends_on?->toDateString(),
            'grace_ends_on' => $subscription->grace_ends_on?->toDateString(),
            'ended_on' => $subscription->ended_on?->toDateString(),
        ];
    }

    /** @return array{value: bool|int|null, reason: string} */
    private static function override(FeatureOverride $override, FeatureKind $kind): array
    {
        return ['value' => $kind === FeatureKind::Flag ? $override->enabled : $override->limit_value, 'reason' => $override->reason];
    }
}
