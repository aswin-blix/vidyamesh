<?php

namespace App\Platform\Imports\Jobs;

use App\Platform\Imports\Enums\BatchStatus;
use App\Platform\Imports\Imports;
use App\Platform\Imports\Models\ImportBatch;
use App\Platform\Modules\Exceptions\ModuleOff;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * One queued step of an import batch, in the school it was started from. A step that cannot go
 * on (an unreadable file, the importer's module switched off) leaves the batch failed with why.
 */
abstract class ImportStep implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public readonly int $batchId) {}

    /** The status the batch must be in for this step to run. */
    abstract protected function expects(): BatchStatus;

    abstract protected function step(Imports $imports, ImportBatch $batch): void;

    public function handle(Imports $imports): void
    {
        $batch = ImportBatch::query()->find($this->batchId);
        if ($batch === null || $batch->status !== $this->expects()) {
            return;
        }

        try {
            $this->step($imports, $batch);
        } catch (ValidationException $invalid) {
            $batch->update(['status' => BatchStatus::Failed, 'failure' => mb_substr((string) collect($invalid->errors())->flatten()->first(), 0, 200)]);
        } catch (ModuleOff) {
            $batch->update(['status' => BatchStatus::Failed, 'failure' => __('imports.module_off')]);
        }
    }

    public function failed(Throwable $e): void
    {
        ImportBatch::query()->whereKey($this->batchId)->update(['status' => BatchStatus::Failed->value, 'failure' => __('imports.step_failed')]);
    }
}
