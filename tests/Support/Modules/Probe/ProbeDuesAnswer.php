<?php

namespace Tests\Support\Modules\Probe;

class ProbeDuesAnswer implements ProbeDues
{
    public function owed(): string
    {
        return '4650.00';
    }
}
