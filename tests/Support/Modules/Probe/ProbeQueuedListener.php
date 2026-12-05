<?php

namespace Tests\Support\Modules\Probe;

use Illuminate\Contracts\Queue\ShouldQueue;

/** The test module's listener, run from the queue. */
class ProbeQueuedListener implements ShouldQueue
{
    public function handle(ProbeEvent $event): void
    {
        ProbeListener::$heard[] = "queued:{$event->what}";
    }
}
