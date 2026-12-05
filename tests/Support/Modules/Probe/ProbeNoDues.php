<?php

namespace Tests\Support\Modules\Probe;

/** The answer where the module is off: nothing is owed to it. */
class ProbeNoDues implements ProbeDues
{
    public function owed(): string
    {
        return '0.00';
    }
}
