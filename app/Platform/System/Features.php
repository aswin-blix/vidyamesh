<?php

namespace App\Platform\System;

/** Which step-by-step features are switched on (config/features.php). */
final class Features
{
    public static function enabled(string $feature): bool
    {
        return (bool) config("features.{$feature}", false);
    }

    /** @return array<string, bool> */
    public static function all(): array
    {
        /** @var array<string, mixed> $features */
        $features = config('features', []);

        return array_map(fn (mixed $on): bool => (bool) $on, $features);
    }
}
