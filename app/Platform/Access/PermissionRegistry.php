<?php

namespace App\Platform\Access;

use App\Platform\Modules\ModuleRegistry;
use App\Platform\Tenancy\Enums\ScopeLevel;
use InvalidArgumentException;

/**
 * Every permission the code defines, collected from the permissions.php file
 * of each area and module. The `permissions` table is a copy, kept in step by
 * `access:sync`.
 *
 * A permission declared in a module's folder belongs to that module, and is held only while
 * the module is on (decision 80). One that belongs to a switchable part of the module names
 * the part: `'feature' => 'transport_gps'`.
 */
final class PermissionRegistry
{
    private const NAME = '/^[a-z][a-z_]*\.[a-z][a-z_]*\.[a-z][a-z_]*$/';

    /** @var array<string, array{module: string, sensitive: bool, impersonation: bool, levels: list<ScopeLevel>, switch: ?string}>|null */
    private ?array $permissions = null;

    /** @param  list<string>|null  $files  the permission files to read; every area's and module's when null */
    public function __construct(private readonly ?array $files = null, private readonly ?ModuleRegistry $modules = null) {}

    /** @return array<string, array{module: string, sensitive: bool, impersonation: bool, levels: list<ScopeLevel>, switch: ?string}> */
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

    /**
     * Permissions Vidyamesh support does not hold while signed in as someone (decision 76).
     *
     * @return list<string>
     */
    public function blockedWhileImpersonating(): array
    {
        return array_keys(array_filter($this->all(), fn (array $p) => ! $p['impersonation']));
    }

    /**
     * The module or part that must be on for each permission that depends on one.
     *
     * @return array<string, string> switch key by permission name
     */
    public function switched(): array
    {
        return array_filter(array_map(fn (array $p) => $p['switch'], $this->all()), fn (?string $switch) => $switch !== null);
    }

    /** @return list<string> */
    public function files(): array
    {
        if ($this->files !== null) {
            return $this->files;
        }

        return [
            ...(glob(app_path('Platform').'/*/permissions.php') ?: []),
            ...array_values(array_filter(array_map(fn (string $folder) => "{$folder}/permissions.php", $this->modules()->folders()), is_file(...))),
        ];
    }

    private function modules(): ModuleRegistry
    {
        return $this->modules ?? app(ModuleRegistry::class);
    }

    /** @return array<string, array{module: string, sensitive: bool, impersonation: bool, levels: list<ScopeLevel>, switch: ?string}> */
    private function load(): array
    {
        $permissions = [];

        foreach ($this->files() as $file) {
            /** @var array<string, array{levels?: list<string>, sensitive?: bool, impersonation?: bool, feature?: string}> $entries */
            $entries = require $file;
            $owner = $this->modules()->ownerOf(dirname($file));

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
                    'impersonation' => (bool) ($entry['impersonation'] ?? true),
                    'levels' => $levels,
                    'switch' => $entry['feature'] ?? $owner,
                ];
            }
        }

        ksort($permissions);

        return $permissions;
    }
}
