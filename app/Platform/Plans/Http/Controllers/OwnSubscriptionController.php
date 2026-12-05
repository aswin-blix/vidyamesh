<?php

namespace App\Platform\Plans\Http\Controllers;

use App\Platform\Plans\Entitlements;
use App\Platform\Plans\FeatureRows;
use App\Platform\Plans\PlanFeatureRegistry;
use Illuminate\Http\JsonResponse;

/** The organization's own subscription, what its plan includes and how much is used (decision 73). */
class OwnSubscriptionController
{
    public function __invoke(Entitlements $entitlements, PlanFeatureRegistry $registry): JsonResponse
    {
        $snapshot = $entitlements->snapshot();
        $schools = array_map(fn (string $name) => ['id' => $name, 'name' => $name], $entitlements->schoolNames());

        return response()->json(['data' => [
            'managed' => $snapshot->managed(),
            'subscription' => FeatureRows::subscription($snapshot->subscription),
            // Schools are named only: their public IDs are not needed here.
            'features' => array_map(function (array $row): array {
                if (isset($row['schools'])) {
                    $row['schools'] = array_map(fn (array $s) => ['name' => $s['name'], 'effective' => $s['effective']], $row['schools']);
                }

                return $row;
            }, FeatureRows::present($snapshot, $registry, $entitlements->usage(), $schools, withOverrides: false)),
        ]]);
    }
}
