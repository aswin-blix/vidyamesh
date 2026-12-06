<?php

namespace App\Platform\Imports;

use App\Platform\Imports\Models\ImportBatch;

/** Handed to an importer for one batch: the batch, and what earlier rows of the file held. */
final class ImportContext
{
    /** @var array<string, array<string, int>> group => value => first row number */
    private array $seen = [];

    public function __construct(public readonly ImportBatch $batch) {}

    /**
     * The row number of an earlier row of this file with the same value in this group, or null.
     * Remembers this row for the rows after it.
     */
    public function seen(string $group, string $value, int $rowNo): ?int
    {
        $key = mb_strtolower(trim($value));
        if ($key === '') {
            return null;
        }
        if (isset($this->seen[$group][$key])) {
            return $this->seen[$group][$key];
        }
        $this->seen[$group][$key] = $rowNo;

        return null;
    }
}
