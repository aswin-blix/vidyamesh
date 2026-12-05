<?php

namespace App\Platform\Console\Implementation;

/**
 * One automatic go-live check from document 16, Section 3 (decision 79). A module declares it
 * in its provider with GoLiveChecks::define(). It runs inside the school's context, so it sees
 * only that school's rows (and its organization's).
 */
interface GoLiveCheck
{
    public function passes(): bool;
}
