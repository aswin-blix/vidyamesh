<?php

namespace App\Platform\Files;

use InvalidArgumentException;

/** The file categories modules accept. */
final class FileCategories
{
    /** @var array<string, FileCategory> */
    private static array $categories = [];

    public static function define(FileCategory $category): void
    {
        self::$categories[$category->key] = $category;
    }

    public static function get(string $key): FileCategory
    {
        return self::$categories[$key] ?? throw new InvalidArgumentException("No file category [{$key}] is defined.");
    }

    public static function has(string $key): bool
    {
        return isset(self::$categories[$key]);
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::$categories);
    }
}
