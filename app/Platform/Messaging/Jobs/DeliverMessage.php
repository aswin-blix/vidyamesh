<?php

namespace App\Platform\Messaging\Jobs;

use App\Platform\Messaging\Models\MessageBatch;
use App\Platform\Messaging\Pipeline;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\RateLimited;

/** One person's message from a batch. Runs in the school it was sent from. */
class DeliverMessage implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    public function __construct(
        public readonly int $batchId,
        public readonly string $recipientType,
        public readonly int $recipientId,
        public readonly bool $afterQuietHours = false,
    ) {}

    /** @return list<object> */
    public function middleware(): array
    {
        return [new RateLimited('messaging')];
    }

    public function handle(Pipeline $pipeline): void
    {
        $batch = MessageBatch::query()->find($this->batchId);

        if ($batch === null) {
            return;
        }

        $holdUntil = $pipeline->deliver($batch, $this->recipientType, $this->recipientId, $this->afterQuietHours);

        if ($holdUntil !== null) {
            self::dispatch($this->batchId, $this->recipientType, $this->recipientId, true)
                ->onQueue($batch->priority->queue())
                ->delay($holdUntil);
        }
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 30, 120, 600];
    }
}
