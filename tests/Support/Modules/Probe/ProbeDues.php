<?php

namespace Tests\Support\Modules\Probe;

/** A contract the test module offers others, like Fees offering a dues check to Examinations. */
interface ProbeDues
{
    public function owed(): string;
}
