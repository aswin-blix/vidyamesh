<?php

namespace Tests\Support\Modules\Probe;

/** Something another part of the system raises, such as a student withdrawn. */
class ProbeEvent
{
    public function __construct(public string $what = 'withdrawn') {}
}
