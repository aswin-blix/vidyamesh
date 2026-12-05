<?php

namespace Tests\Support;

use App\Platform\Console\Implementation\GoLiveCheck;

/** A go-live check that always passes, for a test-only module. */
class ProbeGoLiveCheck implements GoLiveCheck
{
    public function passes(): bool
    {
        return true;
    }
}
