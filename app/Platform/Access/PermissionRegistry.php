<?php

namespace App\Platform\Access;

use App\Platform\Tenancy\Enums\ScopeLevel;
use InvalidArgumentException;

/**
 * Every permission the code defines, collected from the permissions.php file
 * of each area and module. The `permissions` table is a copy, kept in step by
 * `access:sync`.
 */
final class PermissionRegistry
{
    private const NAME = '/^[a-z][a-z_]*\.[a-z][a-z_]*\.[a-z][a-z_]*$/';

    /** @var array<string, array{module: string, sensitive: bool, levels: list<ScopeLevel>}>|null */
    private ?array $permissions = null;

    /** @return array<string, array{module: string, sensitive: bool, levels: list<ScopeLevel>}> */
    public function all(): array
    {
        return $this->permissions ??= $this->load();
    }

    public function has(string $name): bool
    {
        return isset($this->all()[$name]);
    }

    public function grantableAt(string $name, ScopeLevel $level): bool
    {
        return in_array($level, $this->all()[$name]['levels'] ?? [], true);
    }

    /** @return list<string> */
    public function files(): array
    {
        $root = app_path();

        return [
            ...(glob("{$root}/Platform/*/permissions.php") ?: []),
            ...(glob("{$root}/Modules/*/permissions.php") ?: []),
        ];
    }

    /** @return array<string, array{module: string, sensitive: bool, levels: list<ScopeLevel>}> */
    private function load(): array
    {
        $permissions = [];

        foreach ($this->files() as $file) {
            /** @var array<string, array{levels?: list<string>, sensitive?: bool}> $entries */
            $entries = require $file;

            foreach ($entries as $name => $entry) {
                if (preg_match(self::NAME, $name) !== 1) {
                    throw new InvalidArgumentException("Permission [{$name}] in {$file} is not named module.resource.action.");
                }

                if (isset($permissions[$name])) {
                    throw new InvalidArgumentException("Permission [{$name}] is defined twice.");
                }

                $levels = array_map(fn (string $level) => ScopeLevel::from($level), $entry['levels'] ?? []);

                if ($levels === []) {
                    throw new InvalidArgumentException("Permission [{$name}] names no level it can be granted at.");
                }

                $permissions[$name] = [
                    'module' => explode('.', $name)[0],
                    'sensitive' => (bool) ($entry['sensitive'] ?? false),
                    'levels' => $levels,
                ];
            }
        }

        ksort($permissions);

        return $permissions;
    }
}
