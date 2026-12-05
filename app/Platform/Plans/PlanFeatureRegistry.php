<?php

namespace App\Platform\Plans;

use App\Platform\Plans\Enums\FeatureKind;
use InvalidArgumentException;

/**
 * Every feature a plan can switch on or limit, collected from the plan_features.php file
 * beside each area's or module's permissions.php (decision 73). The `features` table is a
 * copy, kept in step by `access:sync`. Labels are in lang/{locale}/plans.php.
 *
 * A feature is declared by the code that checks it, so the catalogue never lists something
 * that nothing enforces.
 */
final class PlanFeatureRegistry
{
    private const KEY = '/^[a-z][a-z_]*$/';

    /** @var array<string, array{module: string, kind: FeatureKind, default: bool|int|null}>|null */
    private ?array $features = null;

    /** @return array<string, array{module: string, kind: FeatureKind, default: bool|int|null}> */
    public function all(): array
    {
        return $this->features ??= $this->load();
    }

    public function has(string $key): bool
    {
        return isset($this->all()[$key]);
    }

    /** @return array{module: string, kind: FeatureKind, default: bool|int|null} */
    public function get(string $key): array
    {
        return $this->all()[$key] ?? throw new InvalidArgumentException("No plan feature [{$key}] is declared.");
    }

    /** @return array<string, array{module: string, kind: FeatureKind, default: bool|int|null}> */
    private function load(): array
    {
        $root = app_path();
        $features = [];

        foreach ([...(glob("{$root}/Platform/*/plan_features.php") ?: []), ...(glob("{$root}/Modules/*/plan_features.php") ?: [])] as $file) {
            $module = strtolower(basename(dirname($file)));
            /** @var array<string, array{kind: string, default?: bool|int|null}> $entries */
            $entries = require $file;

            foreach ($entries as $key => $entry) {
                if (preg_match(self::KEY, $key) !== 1) {
                    throw new InvalidArgumentException("Plan feature [{$key}] in {$file}: use lowercase letters and underscores.");
                }

                if (isset($features[$key])) {
                    throw new InvalidArgumentException("Plan feature [{$key}] is declared twice.");
                }

                $kind = FeatureKind::from($entry['kind']);
                $default = $entry['default'] ?? null;

                if ($kind === FeatureKind::Flag && ! is_bool($default)) {
                    throw new InvalidArgumentException("Plan feature [{$key}] is a flag and needs a true or false default.");
                }

                if ($kind === FeatureKind::Limit && ! ($default === null || (is_int($default) && $default >= 0))) {
                    throw new InvalidArgumentException("Plan feature [{$key}] is a limit and needs a whole number or null (no limit) as its default.");
                }

                $features[$key] = ['module' => $module, 'kind' => $kind, 'default' => $default];
            }
        }

        ksort($features);

        return $features;
    }
}
