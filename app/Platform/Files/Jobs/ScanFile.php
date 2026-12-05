<?php

namespace App\Platform\Files\Jobs;

use App\Platform\Files\FileStorage;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Files\Scanning\ScannerUnavailable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Scans one uploaded file, then makes its thumbnail. Dispatched inside the school's
 * context, which the job carries. If the scanner is down, the file stays pending
 * (visible only to its uploader) and the job tries again.
 */
class ScanFile implements ShouldQueue
{
    use Queueable;

    public int $tries = 10;

    public function __construct(public int $fileId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 60, 300, 900, 1800];
    }

    public function handle(FileStorage $storage): void
    {
        $file = StoredFile::query()->find($this->fileId);

        if ($file === null) {
            return;
        }

        try {
            $storage->scan($file);
        } catch (ScannerUnavailable $e) {
            report($e);
            $this->release($this->backoff()[min($this->attempts() - 1, 4)]);
        }
    }
}
