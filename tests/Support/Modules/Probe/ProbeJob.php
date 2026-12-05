<?php

namespace Tests\Support\Modules\Probe;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** A queued job of the test module. */
class ProbeJob implements ShouldQueue
{
    use Queueable;

    public static int $runs = 0;

    public function handle(): void
    {
        self::$runs++;
    }
}
