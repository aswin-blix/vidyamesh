<?php

namespace App\Platform\Console\Subscriptions;

use App\Platform\Audit\AuditLogger;
use App\Platform\Plans\Enums\FeatureKind;
use App\Platform\Plans\Models\Feature;
use App\Platform\Plans\Models\FeatureOverride;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Validation\ValidationException;

/**
 * A feature set differently from the plan for one organization or one of its schools, with a
 * reason (decision 73). A limit covers the whole organization, so it has no school override.
 */
final class FeatureOverrides
{
    public function __construct(private readonly AuditLogger $audit, private readonly Tenancy $tenancy) {}

    public function set(Organization $organization, string $key, ?School $school, bool|int|null $value, string $reason): FeatureOverride
    {
        $feature = $this->feature($key);

        if ($feature->kind === FeatureKind::Limit && $school !== null) {
            throw ValidationException::withMessages(['school' => __('console.overrides.limit_whole_organization')]);
        }

        if ($feature->kind === FeatureKind::Flag && ! is_bool($value)) {
            throw ValidationException::withMessages(['value' => __('console.overrides.flag_value')]);
        }

        if ($feature->kind === FeatureKind::Limit && is_bool($value)) {
            throw ValidationException::withMessages(['value' => __('console.overrides.limit_value')]);
        }

        $override = $this->find($organization, $feature, $school) ?? (new FeatureOverride)->setConnection('platform')->forceFill([
            'organization_id' => $organization->id,
            'school_id' => $school?->id,
            'feature_id' => $feature->id,
        ]);
        $old = $override->exists ? $this->value($override, $feature) : null;

        $override->forceFill([
            'enabled' => $feature->kind === FeatureKind::Flag ? $value : true,
            'limit_value' => $feature->kind === FeatureKind::Limit ? $value : null,
            'reason' => $reason,
            'created_by' => $this->tenancy->current()?->userId,
        ])->save();

        $this->audit->record('feature_override.set', $override, $old === null ? null : ['value' => $old], ['feature' => $key, 'school' => $school?->slug, 'value' => $this->value($override, $feature)], $reason, label: $school->name ?? $organization->name);

        return $override;
    }

    public function remove(Organization $organization, string $key, ?School $school, string $reason): void
    {
        $feature = $this->feature($key);
        $override = $this->find($organization, $feature, $school) ?? throw ValidationException::withMessages(['feature' => __('console.overrides.none')]);
        $old = $this->value($override, $feature);

        $override->delete();
        $this->audit->record('feature_override.removed', $override, ['feature' => $key, 'school' => $school?->slug, 'value' => $old], null, $reason, label: $school->name ?? $organization->name);
    }

    private function feature(string $key): Feature
    {
        return Feature::on('platform')->where('key', $key)->whereNull('removed_at')->first()
            ?? throw ValidationException::withMessages(['feature' => __('console.overrides.unknown')]);
    }

    private function find(Organization $organization, Feature $feature, ?School $school): ?FeatureOverride
    {
        return FeatureOverride::on('platform')->where('organization_id', $organization->id)->where('feature_id', $feature->id)
            ->when($school === null, fn ($q) => $q->whereNull('school_id'), fn ($q) => $q->where('school_id', $school?->id))
            ->first();
    }

    private function value(FeatureOverride $override, Feature $feature): bool|int|null
    {
        return $feature->kind === FeatureKind::Flag ? $override->enabled : $override->limit_value;
    }
}
