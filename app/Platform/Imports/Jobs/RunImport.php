<?php

namespace App\Platform\Imports\Jobs;

use App\Platform\Imports\Enums\BatchStatus;
use App\Platform\Imports\Imports;
use App\Platform\Imports\Models\ImportBatch;

/** The live run: saves the rows that passed. */
final class RunImport extends ImportStep
{
    protected function expects(): BatchStatus
    {
        return BatchStatus::Running;
    }

    protected function step(Imports $imports, ImportBatch $batch): void
    {
        $imports->persist($batch);
    }
}
