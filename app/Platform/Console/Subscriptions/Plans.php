<?php

namespace App\Platform\Console\Subscriptions;

use App\Platform\Audit\AuditLogger;
use App\Platform\Plans\Enums\FeatureKind;
use App\Platform\Plans\Models\Feature;
use App\Platform\Plans\Models\Plan;
use App\Platform\Plans\Models\PlanFeature;
use App\Platform\Plans\Models\Subscription;
use App\Platform\Plans\PlanFeatureRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Creating, changing and deleting plans with their features (decision 73). */
final class Plans
{
    private const FIELDS = ['code', 'name', 'description', 'billing_unit', 'price', 'trial_days', 'is_sample', 'is_active'];

    public function __construct(private readonly AuditLogger $audit, private readonly PlanFeatureRegistry $registry) {}

    /**
     * @param  array<string, mixed>  $fields  the plan's own columns
     * @param  array<string, array{enabled?: bool, limit?: ?int}>  $features  by feature key; keys left out keep their value
     */
    public function save(?Plan $plan, array $fields, array $features): Plan
    {
        $creating = $plan === null;
        $plan ??= (new Plan)->setConnection('platform');
        $old = $creating ? null : $this->values($plan);

        DB::connection('platform')->transaction(function () use ($plan, $fields, $features, $creating) {
            $plan->forceFill(array_intersect_key($fields, array_flip($creating ? self::FIELDS : array_diff(self::FIELDS, ['code']))))->save();

            $catalogue = Feature::on('platform')->whereNull('removed_at')->get()->keyBy('key');

            foreach ($catalogue as $key => $feature) {
                $given = $features[$key] ?? null;
                $row = PlanFeature::on('platform')->firstOrNew(['plan_id' => $plan->id, 'feature_id' => $feature->id]);

                if ($given === null && $row->exists) {
                    continue;
                }

                // A new plan takes each feature's declared default unless the form says otherwise.
                $default = $this->registry->has($key) ? $this->registry->get($key)['default'] : null;
                $given ??= $feature->kind === FeatureKind::Flag ? ['enabled' => (bool) $default] : ['limit' => is_int($default) ? $default : null];

                $row->forceFill($feature->kind === FeatureKind::Flag
                    ? ['enabled' => (bool) ($given['enabled'] ?? false), 'limit_value' => null]
                    : ['enabled' => true, 'limit_value' => $given['limit'] ?? null])->save();
            }
        });

        $new = $this->values($plan->refresh());

        if ($creating) {
            $this->audit->record('plan.created', $plan, null, $new, label: $plan->name);
        } else {
            $changed = array_keys(array_diff_assoc(array_map(fn ($v) => json_encode($v), $new), array_map(fn ($v) => json_encode($v), (array) $old)));
            if ($changed !== []) {
                $this->audit->record('plan.updated', $plan, array_intersect_key((array) $old, array_flip($changed)), array_intersect_key($new, array_flip($changed)), label: $plan->name);
            }
        }

        return $plan;
    }

    /** Only a plan no subscription has used; any other is retired instead. */
    public function delete(Plan $plan): void
    {
        if (Subscription::on('platform')->where('plan_id', $plan->id)->exists()) {
            throw ValidationException::withMessages(['plan' => __('console.plans.in_use')]);
        }

        $old = $this->values($plan);
        $plan->delete();
        $this->audit->record('plan.deleted', $plan, $old, null, label: $plan->name);
    }

    /** @return array<string, mixed> */
    private function values(Plan $plan): array
    {
        $features = PlanFeature::on('platform')->with('feature')->where('plan_id', $plan->id)->get()
            ->mapWithKeys(fn (PlanFeature $row) => ["feature.{$row->feature->key}" => $row->feature->kind === FeatureKind::Flag ? $row->enabled : $row->limit_value])
            ->sortKeys()->all();

        return [
            ...array_intersect_key($plan->attributesToArray(), array_flip(self::FIELDS)),
            'billing_unit' => $plan->billing_unit->value,
            ...$features,
        ];
    }
}
