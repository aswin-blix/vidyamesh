<?php

namespace App\Platform\Imports;

/**
 * What an importer finds about one row beyond its columns: errors stop the row,
 * warnings (a possible duplicate) are shown for the person to decide.
 */
final class RowCheck
{
    /** @var array<string, string> column key, or "row", => message */
    public array $errors = [];

    /** @var list<string> */
    public array $warnings = [];

    public function error(string $column, string $message): self
    {
        $this->errors[$column] ??= $message;

        return $this;
    }

    public function warn(string $message): self
    {
        $this->warnings[] = $message;

        return $this;
    }
}
