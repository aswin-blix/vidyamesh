<?php

namespace App\Platform\Console\Domains;

/** Reads DNS records, so a custom domain can be checked before it is trusted (decision 72). */
interface DnsLookup
{
    /** @return list<string> the targets of the host's CNAME records, lower case, without the final dot */
    public function cnames(string $host): array;

    /** @return list<string> the texts of the host's TXT records */
    public function texts(string $host): array;
}
