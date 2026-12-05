<?php

namespace App\Platform\Modules;

use App\Platform\Modules\Exceptions\ModuleOff;
use Closure;

/**
 * Which module each engine definition belongs to (decision 80).
 *
 * Whatever a module's provider defines while it boots (a document type, a message template,
 * an approval workflow, a custom field entity, a number series, a file category, a go-live
 * check) is recorded as that module's, without the module saying so. The engines then leave
 * it out of a school's lists, and refuse its use, while the module is off there. What the
 * platform itself defines belongs to nobody and is always usable.
 */
final class Ownership
{
    private static ?string $declaring = null;

    /** @var array<string, array<string, string>> module by kind of definition, then key */
    private static array $owners = [];

    /** Run a module's declarations; everything defined inside belongs to the module. */
    public static function declaring(string $module, Closure $declarations): void
    {
        $before = self::$declaring;
        self::$declaring = $module;

        try {
            $declarations();
        } finally {
            self::$declaring = $before;
        }
    }

    /** Called by an engine's registry when something is defined. */
    public static function record(string $kind, string $key): void
    {
        if (self::$declaring === null) {
            unset(self::$owners[$kind][$key]);
        } else {
            self::$owners[$kind][$key] = self::$declaring;
        }
    }

    /** @return list<string> every kind of definition recorded so far */
    public static function kinds(): array
    {
        return array_keys(self::$owners);
    }

    /**
     * Every definition of one kind that belongs to a module.
     *
     * @return array<string, string> module by key
     */
    public static function owned(string $kind): array
    {
        return self::$owners[$kind] ?? [];
    }

    public static function of(string $kind, string $key): ?string
    {
        return self::$owners[$kind][$key] ?? null;
    }

    /** Whether the definition can be listed and used here: its module is on, or it has none. */
    public static function usable(string $kind, string $key): bool
    {
        $owner = self::of($kind, $key);

        return $owner === null || app(Modules::class)->serves($owner);
    }

    /** @throws ModuleOff */
    public static function require(string $kind, string $key): void
    {
        if (! self::usable($kind, $key)) {
            throw new ModuleOff((string) self::of($kind, $key), "[{$key}]");
        }
    }

    /**
     * The entries of a registry that can be listed here.
     *
     * @template T
     *
     * @param  array<string, T>  $definitions  by key
     * @return array<string, T>
     */
    public static function only(string $kind, array $definitions): array
    {
        return array_filter($definitions, fn (string $key) => self::usable($kind, $key), ARRAY_FILTER_USE_KEY);
    }

    /**
     * The keys of one kind whose module is off here, for leaving their records out of a query.
     *
     * @return list<string>
     */
    public static function off(string $kind): array
    {
        return array_values(array_filter(array_keys(self::$owners[$kind] ?? []), fn (string $key) => ! self::usable($kind, $key)));
    }
}
