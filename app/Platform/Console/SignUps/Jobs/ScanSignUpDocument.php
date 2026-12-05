<?php

namespace App\Platform\Console\SignUps\Jobs;

use App\Platform\Console\SignUps\Models\SignUpDocument;
use App\Platform\Console\SignUps\SignUps;
use App\Platform\Files\Scanning\ScannerUnavailable;
use App\Platform\Tenancy\Queue\PlatformJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Scans a sign-up document. It belongs to no school, so the job runs in platform scope. */
class ScanSignUpDocument implements PlatformJob, ShouldQueue
{
    use Queueable;

    public int $tries = 10;

    public function __construct(public int $documentId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 60, 300, 900, 1800];
    }

    public function handle(SignUps $signUps): void
    {
        $document = SignUpDocument::query()->find($this->documentId);

        if ($document === null) {
            return;
        }

        try {
            $signUps->scan($document);
        } catch (ScannerUnavailable $e) {
            report($e);
            $this->release($this->backoff()[min($this->attempts() - 1, 4)]);
        }
    }
}
