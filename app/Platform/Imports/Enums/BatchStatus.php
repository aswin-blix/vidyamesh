<?php

namespace App\Platform\Imports\Enums;

/** Where an import batch stands (decision 84). */
enum BatchStatus: string
{
    // The file is being read into rows.
    case Reading = 'reading';
    // Rows are read; the person maps the file's headers to columns.
    case Mapping = 'mapping';
    // The dry run is checking every row.
    case Checking = 'checking';
    // Checked: the preview is ready, nothing is written yet.
    case Checked = 'checked';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';
    case RolledBack = 'rolled_back';
}
