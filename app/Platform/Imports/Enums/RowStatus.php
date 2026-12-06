<?php

namespace App\Platform\Imports\Enums;

/** One row of an import batch (decision 84). */
enum RowStatus: string
{
    case New = 'new';
    case Ok = 'ok';
    // Can be imported; the person should look at it first (a possible duplicate).
    case Warning = 'warning';
    case Error = 'error';
    case Imported = 'imported';
    // Passed the dry run but could not be saved in the live run.
    case Failed = 'failed';
    case RolledBack = 'rolled_back';

    public function importable(): bool
    {
        return $this === self::Ok || $this === self::Warning;
    }
}
