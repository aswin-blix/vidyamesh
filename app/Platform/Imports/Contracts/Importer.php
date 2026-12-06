<?php

namespace App\Platform\Imports\Contracts;

use App\Platform\Imports\ImportColumn;
use App\Platform\Imports\ImportContext;
use App\Platform\Imports\RowCheck;
use Illuminate\Database\Eloquent\Model;

/**
 * What a module writes to import one kind of record (decision 84). The engine does the
 * template, reading, mapping, checking, preview, queueing, error file and rollback.
 * Every method runs in the school's context.
 */
interface Importer
{
    /** @return list<ImportColumn> */
    public function columns(): array;

    /** The custom field entity whose fields become extra columns, or null. */
    public function customFieldEntity(): ?string;

    /** For lookup columns: the matching record's key for this text, or null if none matches. */
    public function lookup(string $column, string $text): int|string|null;

    /**
     * Checks a row whose columns are each valid: rules across columns, records that already
     * exist, and earlier rows of the same file (through the context).
     *
     * @param  array<string, mixed>  $values  normalised, by column key; custom fields under "custom_fields"
     */
    public function check(array $values, int $rowNo, ImportContext $context): RowCheck;

    /**
     * Saves one checked row and returns the record it made. Runs inside its own transaction.
     *
     * @param  array<string, mixed>  $values
     */
    public function persist(array $values, ImportContext $context): Model;

    /** Whether the record has been used since it was imported, so the batch can no longer be undone. */
    public function inUse(Model $record): bool;

    /** Takes back a record made by this importer: removes it, or cancels it if it must be kept (rule 7). */
    public function undo(Model $record): void;
}
