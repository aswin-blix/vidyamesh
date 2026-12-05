<?php

namespace Tests\Support;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Writes a note in whatever school the job runs in. */
class WriteNoteJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $body) {}

    public function handle(): void
    {
        ProbeNote::create(['body' => $this->body]);
    }
}
