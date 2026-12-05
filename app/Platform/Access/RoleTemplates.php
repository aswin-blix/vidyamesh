<?php

namespace App\Platform\Access;

use App\Platform\Identity\Enums\MemberType;
use App\Platform\Tenancy\Enums\ScopeLevel;
use InvalidArgumentException;

/**
 * The default roles from docs/architecture/08, as listed in role_templates.php.
 *
 * @phpstan-type Template array{key: string, level: ScopeLevel, name: string, description: string, permissions: list<string>, assign_to: ?MemberType}
 */
final class RoleTemplates
{
    /** @var array<string, Template>|null */
    private ?array $templates = null;

    public function __construct(private readonly PermissionRegistry $registry) {}

    /** @return array<string, Template> */
    public function all(): array
    {
        return $this->templates ??= $this->load();
    }

    /** @return array<string, Template> */
    public function forLevel(ScopeLevel $level): array
    {
        return array_filter($this->all(), fn (array $t): bool => $t['level'] === $level);
    }

    /** The template given automatically with a membership of this type, if any. */
    public function automaticFor(MemberType $type): ?string
    {
        foreach ($this->all() as $key => $template) {
            if ($template['assign_to'] === $type) {
                return $key;
            }
        }

        return null;
    }

    /**
     * A fingerprint of a permission list, to tell whether a school has edited a copied role.
     *
     * @param  list<string>  $permissions
     */
    public static function hash(array $permissions): string
    {
        $permissions = array_values(array_unique($permissions));
        sort($permissions);

        return hash('sha256', implode("\n", $permissions));
    }

    /** @return array<string, Template> */
    private function load(): array
    {
        /** @var array<string, array{level: string, name: string, description: string, permissions: list<string>, assign_to?: string}> $entries */
        $entries = require __DIR__.'/role_templates.php';
        $templates = [];

        foreach ($entries as $key => $entry) {
            $level = ScopeLevel::from($entry['level']);

            foreach ($entry['permissions'] as $permission) {
                if (! $this->registry->has($permission)) {
                    throw new InvalidArgumentException("Role template [{$key}] names [{$permission}], which no permissions.php file defines.");
                }

                if (! $this->registry->grantableAt($permission, $level)) {
                    throw new InvalidArgumentException("Role template [{$key}] cannot include [{$permission}] at the {$level->value} level.");
                }
            }

            $templates[$key] = [
                'key' => $key,
                'level' => $level,
                'name' => $entry['name'],
                'description' => $entry['description'],
                'permissions' => $entry['permissions'],
                'assign_to' => isset($entry['assign_to']) ? MemberType::from($entry['assign_to']) : null,
            ];
        }

        return $templates;
    }
}
