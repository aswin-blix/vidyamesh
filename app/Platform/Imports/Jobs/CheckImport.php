<?php

namespace App\Platform\Imports\Jobs;

use App\Platform\Imports\Enums\BatchStatus;
use App\Platform\Imports\Imports;
use App\Platform\Imports\Models\ImportBatch;

/** The dry run: checks every row, writes nothing outside the batch. */
final class CheckImport extends ImportStep
{
    protected function expects(): BatchStatus
    {
        return BatchStatus::Checking;
    }

    protected function step(Imports $imports, ImportBatch $batch): void
    {
        $imports->check($batch);
    }
}
