<?php

namespace App\Platform\Tenancy\Exceptions;

use RuntimeException;

/** Code tried to place or move a record outside the current tenant boundary. */
class TenantBoundaryViolation extends RuntimeException
{
    public static function platformScope(string $model): self
    {
        return new self("{$model} cannot be reached through the tenant connection in platform scope. Use a Platform Console action.");
    }

    public static function immutable(string $model, string $column): self
    {
        return new self("{$column} of {$model} cannot be changed after the record is created.");
    }

    public static function schoolRequired(string $model): self
    {
        return new self("{$model} belongs to a school. In organization scope the school must be set explicitly.");
    }

    public static function consoleOnly(string $model): self
    {
        return new self("{$model} records are created only by Platform Console actions.");
    }
}
