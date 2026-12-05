<?php

namespace App\Platform\Console\Domains;

/** DNS through PHP's own resolver. */
final class SystemDnsLookup implements DnsLookup
{
    public function cnames(string $host): array
    {
        $records = @dns_get_record($host, DNS_CNAME) ?: [];

        return array_map(fn (array $r) => rtrim(strtolower((string) ($r['target'] ?? '')), '.'), $records);
    }

    public function texts(string $host): array
    {
        $records = @dns_get_record($host, DNS_TXT) ?: [];

        return array_map(fn (array $r) => (string) ($r['txt'] ?? ''), $records);
    }
}
