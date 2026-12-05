<?php

namespace App\Platform\System;

use App\Platform\Modules\Modules;
use App\Platform\Plans\Entitlements;
use App\Platform\Tenancy\Tenancy;

/**
 * Which features the screen may show.
 *
 * Two switches (decision 73): config/features.php says whether a feature is built yet
 * (decision 52), and the organization's plan says whether it is included. A plan flag is
 * on only when both say so; inside a school or organization the plan's flags are listed too.
 * A module, or a part of one a school can switch, is on only when the school has also
 * switched it on (decision 80).
 */
final class Features
{
    /** Built yet (config/features.php). */
    public static function enabled(string $feature): bool
    {
        return (bool) config("features.{$feature}", false);
    }

    /** @return array<string, bool> */
    public static function all(): array
    {
        /** @var array<string, mixed> $features */
        $features = config('features', []);
        $built = array_map(fn (mixed $on): bool => (bool) $on, $features);

        $context = app(Tenancy::class)->current();
        if ($context === null || $context->isPlatform()) {
            return $built;
        }

        $plan = app(Entitlements::class)->flags();

        foreach ($plan as $key => $included) {
            $built[$key] = $included && (! array_key_exists($key, $built) || $built[$key]);
        }

        foreach (app(Modules::class)->all() as $key => $on) {
            $built[$key] = $on;
        }

        return $built;
    }
}
