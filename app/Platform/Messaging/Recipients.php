<?php

namespace App\Platform\Messaging;

use App\Platform\Messaging\Contracts\MessageRecipient;
use Closure;
use InvalidArgumentException;

/**
 * Who messages can go to. Each type registers how to find a person by ID in the current
 * school: `member` (staff and organization members) here, `guardian` by the Guardians module
 * (decision 121).
 */
final class Recipients
{
    /** @var array<string, Closure(int): ?MessageRecipient> */
    private static array $finders = [];

    /** @param Closure(int): ?MessageRecipient $finder */
    public static function register(string $type, Closure $finder): void
    {
        self::$finders[$type] = $finder;
    }

    public static function find(string $type, int $id): ?MessageRecipient
    {
        $finder = self::$finders[$type] ?? throw new InvalidArgumentException("No recipient type [{$type}] is registered.");

        return $finder($id);
    }
}
