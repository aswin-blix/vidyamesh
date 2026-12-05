<?php

namespace App\Platform\Modules;

use App\Platform\Modules\Enums\ModuleKind;
use InvalidArgumentException;

/**
 * Every business module, read from the `module.php` in each folder under app/Modules
 * (decision 80; docs/architecture/11, Section 14).
 *
 * A module's permissions, routes and plan features are tied to it by the folder they are
 * declared in, so nothing a module owns can be left outside its switch by mistake.
 */
final class ModuleRegistry
{
    private const KEY = '/^[a-z][a-z_]*$/';

    /** @var array<string, ModuleDefinition>|null */
    private ?array $modules = null;

    /** @param  list<string>|null  $folders  the module folders to read; every folder under app/Modules when null */
    public function __construct(private readonly ?array $folders = null) {}

    /** @return array<string, ModuleDefinition> */
    public function all(): array
    {
        return $this->modules ??= $this->load();
    }

    public function has(string $key): bool
    {
        return isset($this->all()[$key]);
    }

    public function get(string $key): ModuleDefinition
    {
        return $this->all()[$key] ?? throw new InvalidArgumentException("No module [{$key}] is declared.");
    }

    /** @return array<string, ModuleDefinition> */
    public function optional(): array
    {
        return array_filter($this->all(), fn (ModuleDefinition $module) => ! $module->isCore());
    }

    /** The module a file belongs to, by the folder it sits in; null for platform code. */
    public function ownerOf(string $path): ?string
    {
        $path = self::clean($path);

        foreach ($this->all() as $module) {
            if ($path === $module->folder || str_starts_with($path, $module->folder.'/')) {
                return $module->key;
            }
        }

        return null;
    }

    /**
     * The optional modules that need this one, directly or through another.
     *
     * @return list<string>
     */
    public function dependents(string $key): array
    {
        $found = [];
        $queue = [$key];

        while ($queue !== []) {
            $current = array_shift($queue);

            foreach ($this->all() as $module) {
                if (in_array($current, $module->requires, true) && ! in_array($module->key, $found, true)) {
                    $found[] = $module->key;
                    $queue[] = $module->key;
                }
            }
        }

        return $found;
    }

    /**
     * Everything this module needs, directly or through another, nearest last.
     *
     * @return list<string>
     */
    public function requirements(string $key): array
    {
        $found = [];

        foreach ($this->get($key)->requires as $required) {
            foreach ([...$this->requirements($required), $required] as $each) {
                if (! in_array($each, $found, true)) {
                    $found[] = $each;
                }
            }
        }

        return $found;
    }

    /** @return list<string> */
    public function folders(): array
    {
        return array_map(self::clean(...), $this->folders ?? (glob(app_path('Modules').'/*', GLOB_ONLYDIR) ?: []));
    }

    /** @return array<string, ModuleDefinition> */
    private function load(): array
    {
        $modules = [];

        foreach ($this->folders() as $folder) {
            $file = "{$folder}/module.php";

            if (! is_file($file)) {
                throw new InvalidArgumentException("Module folder [{$folder}] has no module.php.");
            }

            /** @var array{key?: string, kind?: string, requires?: list<string>, works_with?: list<string>} $entry */
            $entry = require $file;
            $key = $entry['key'] ?? '';

            if (preg_match(self::KEY, $key) !== 1) {
                throw new InvalidArgumentException("Module key [{$key}] in {$file}: use lowercase letters and underscores.");
            }

            if (isset($modules[$key])) {
                throw new InvalidArgumentException("Module [{$key}] is declared twice.");
            }

            $modules[$key] = new ModuleDefinition(
                $key,
                ModuleKind::from($entry['kind'] ?? ''),
                $entry['requires'] ?? [],
                $entry['works_with'] ?? [],
                $folder,
            );
        }

        foreach ($modules as $module) {
            foreach ([...$module->requires, ...$module->worksWith] as $other) {
                if (! isset($modules[$other]) || $other === $module->key) {
                    throw new InvalidArgumentException("Module [{$module->key}] names [{$other}], which is not another module.");
                }
            }

            foreach ($module->requires as $required) {
                // A core module is always on, so nothing needs to say it requires one; and a core
                // module that needed an optional one could be switched off through it.
                if ($modules[$required]->isCore()) {
                    throw new InvalidArgumentException("Module [{$module->key}] requires [{$required}], which is core and always on. Leave it out.");
                }

                if ($module->isCore()) {
                    throw new InvalidArgumentException("Core module [{$module->key}] cannot require the optional module [{$required}].");
                }
            }
        }

        foreach (array_keys($modules) as $key) {
            self::refuseCycle($modules, $key, []);
        }

        ksort($modules);

        return $modules;
    }

    /**
     * @param  array<string, ModuleDefinition>  $modules
     * @param  list<string>  $path
     */
    private static function refuseCycle(array $modules, string $key, array $path): void
    {
        if (in_array($key, $path, true)) {
            throw new InvalidArgumentException('Modules require each other in a circle: '.implode(' → ', [...$path, $key]).'.');
        }

        foreach ($modules[$key]->requires as $required) {
            self::refuseCycle($modules, $required, [...$path, $key]);
        }
    }

    private static function clean(string $path): string
    {
        return rtrim(str_replace('\\', '/', $path), '/');
    }
}
