<?php

namespace App\Platform\Imports\Jobs;

use App\Platform\Imports\Enums\BatchStatus;
use App\Platform\Imports\Imports;
use App\Platform\Imports\Models\ImportBatch;

/** Reads the uploaded file into rows and proposes a mapping. */
final class ReadImport extends ImportStep
{
    protected function expects(): BatchStatus
    {
        return BatchStatus::Reading;
    }

    protected function step(Imports $imports, ImportBatch $batch): void
    {
        $imports->read($batch);
    }
}
