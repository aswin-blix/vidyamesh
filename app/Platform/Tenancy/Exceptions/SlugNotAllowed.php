<?php

namespace App\Platform\Tenancy\Exceptions;

use DomainException;

class SlugNotAllowed extends DomainException
{
    public static function reserved(string $slug): self
    {
        return new self("The address \"{$slug}\" is reserved.");
    }

    public static function malformed(string $slug): self
    {
        return new self("The address \"{$slug}\" may contain only lowercase letters, digits, and hyphens, and must be 3 to 50 characters long.");
    }

    public static function taken(string $slug): self
    {
        return new self("The address \"{$slug}\" is already in use.");
    }
}
