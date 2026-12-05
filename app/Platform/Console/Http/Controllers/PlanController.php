<?php

namespace App\Platform\Console\Http\Controllers;

use App\Platform\Console\Http\Requests\SavePlanRequest;
use App\Platform\Console\Subscriptions\Plans;
use App\Platform\Plans\Enums\FeatureKind;
use App\Platform\Plans\Enums\SubscriptionStatus;
use App\Platform\Plans\Models\Plan;
use App\Platform\Plans\Models\PlanFeature;
use App\Platform\Plans\Models\Subscription;
use App\Platform\Plans\PlanFeatureRegistry;
use Illuminate\Http\JsonResponse;

/** The plans on sale, with their features and limits (decision 73). */
class PlanController
{
    public function __construct(private readonly Plans $plans, private readonly PlanFeatureRegistry $registry) {}

    public function index(): JsonResponse
    {
        $plans = Plan::on('platform')->orderByDesc('is_active')->orderBy('price')->orderBy('name')->get();

        return response()->json([
            'data' => $plans->map(fn (Plan $plan) => $this->present($plan))->all(),
            'meta' => [
                'features' => collect($this->registry->all())
                    ->map(fn (array $d, string $key) => ['key' => $key, 'module' => $d['module'], 'kind' => $d['kind']->value])
                    ->values()->all(),
            ],
        ]);
    }

    public function store(SavePlanRequest $request): JsonResponse
    {
        $data = $request->validated();
        $plan = $this->plans->save(null, $data, (array) ($data['features'] ?? []));

        return response()->json(['data' => $this->present($plan)], 201);
    }

    public function update(SavePlanRequest $request, string $plan): JsonResponse
    {
        $data = $request->validated();
        $row = $this->plans->save(self::find($plan), $data, (array) ($data['features'] ?? []));

        return response()->json(['data' => $this->present($row)]);
    }

    public function destroy(string $plan): JsonResponse
    {
        $this->plans->delete(self::find($plan));

        return response()->json(null, 204);
    }

    public static function find(string $ulid): Plan
    {
        return Plan::on('platform')->where('ulid', $ulid)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function present(Plan $plan): array
    {
        $features = PlanFeature::on('platform')->with('feature')->where('plan_id', $plan->id)->get()
            ->filter(fn (PlanFeature $row) => $row->feature->removed_at === null)
            ->mapWithKeys(fn (PlanFeature $row) => [$row->feature->key => $row->feature->kind === FeatureKind::Flag ? $row->enabled : $row->limit_value]);

        return [
            'id' => $plan->ulid,
            'code' => $plan->code,
            'name' => $plan->name,
            'description' => $plan->description,
            'billing_unit' => $plan->billing_unit->value,
            'price' => $plan->price,
            'trial_days' => $plan->trial_days,
            'is_sample' => $plan->is_sample,
            'is_active' => $plan->is_active,
            'features' => (object) $features->all(),
            'organizations' => Subscription::on('platform')->where('plan_id', $plan->id)->whereIn('status', SubscriptionStatus::currentValues())->count(),
            'ever_used' => Subscription::on('platform')->where('plan_id', $plan->id)->exists(),
        ];
    }
}
