<?php

namespace Tests\Support;

use App\Platform\Console\Domains\DnsLookup;

/** DNS answers a test sets up. */
final class FakeDns implements DnsLookup
{
    /** @var array<string, list<string>> */
    public array $cnames = [];

    /** @var array<string, list<string>> */
    public array $texts = [];

    public function cnames(string $host): array
    {
        return $this->cnames[$host] ?? [];
    }

    public function texts(string $host): array
    {
        return $this->texts[$host] ?? [];
    }
}
