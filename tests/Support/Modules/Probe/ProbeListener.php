<?php

namespace Tests\Support\Modules\Probe;

/** The test module's listener, run at once. */
class ProbeListener
{
    /** @var list<string> */
    public static array $heard = [];

    public function handle(ProbeEvent $event): void
    {
        self::$heard[] = "now:{$event->what}";
    }
}
