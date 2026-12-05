<?php

namespace App\Platform\Console\Domains;

use App\Platform\Audit\AuditLogger;
use App\Platform\Console\Subscriptions\OrganizationPlan;
use App\Platform\Tenancy\DomainResolver;
use App\Platform\Tenancy\Enums\DomainKind;
use App\Platform\Tenancy\Models\Domain;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A school's own domain names (decision 72): added unverified with a token, verified from DNS,
 * made the school's main address, or removed. The platform subdomain always keeps working.
 */
class CustomDomains
{
    public function __construct(
        private readonly DnsLookup $dns,
        private readonly DomainResolver $resolver,
        private readonly AuditLogger $audit,
        private readonly OrganizationPlan $plans,
    ) {}

    /** The name a custom domain's CNAME must point at. */
    public static function target(): string
    {
        return 'domains.'.config('tenancy.base_domain');
    }

    /** The TXT record that proves control of a domain that cannot have a CNAME. */
    public static function txtName(string $host): string
    {
        return "_vidyamesh.{$host}";
    }

    public function add(School $school, string $host): Domain
    {
        $host = DomainResolver::normalize($host);
        $base = (string) config('tenancy.base_domain');

        if (! preg_match('/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host)) {
            throw ValidationException::withMessages(['host' => __('console.domain_malformed')]);
        }
        if ($host === $base || str_ends_with($host, ".{$base}")) {
            throw ValidationException::withMessages(['host' => __('console.domain_ours')]);
        }
        if (Domain::on('platform')->where('host', $host)->exists()) {
            throw ValidationException::withMessages(['host' => __('console.domain_taken')]);
        }
        if (! $this->plans->snapshot(Organization::on('platform')->findOrFail($school->organization_id))->allows('custom_domains', $school->id)) {
            throw ValidationException::withMessages(['host' => __('console.domain_not_in_plan')]);
        }

        $domain = Domain::on('platform')->create([
            'host' => $host,
            'organization_id' => $school->organization_id,
            'school_id' => $school->id,
            'kind' => DomainKind::Custom,
            'is_primary' => false,
            'verified_at' => null,
            'verification_token' => Str::lower(Str::random(32)),
        ]);
        $this->audit->record('domain.added', $domain, null, ['host' => $host, 'school' => $school->slug], label: $host);

        return $domain;
    }

    /** Check DNS now. Returns whether the domain is verified. */
    public function verify(Domain $domain): bool
    {
        if ($domain->verified_at !== null) {
            return true;
        }

        $cnames = $this->dns->cnames($domain->host);
        $texts = $this->dns->texts(self::txtName($domain->host));
        $proved = in_array(self::target(), $cnames, true)
            || ($domain->verification_token !== null && in_array($domain->verification_token, array_map('trim', $texts), true));

        if (! $proved) {
            return false;
        }

        $domain->forceFill(['verified_at' => CarbonImmutable::now('UTC')])->save();
        $this->resolver->forget($domain->host);
        $this->audit->record('domain.verified', $domain, null, ['host' => $domain->host], label: $domain->host);

        return true;
    }

    /**
     * Check DNS again for unverified custom domains added since a time (`domains:check`, hourly,
     * decision 74). A school sets its DNS record after adding the domain; nobody need press Check now.
     *
     * @return int how many became verified
     */
    public function checkRecent(CarbonImmutable $since): int
    {
        $verified = 0;

        Domain::on('platform')->where('kind', DomainKind::Custom->value)->whereNull('verified_at')
            ->where('created_at', '>=', $since)->orderBy('id')
            ->each(function (Domain $domain) use (&$verified) {
                if ($this->verify($domain)) {
                    $verified++;
                }
            });

        return $verified;
    }

    /** Make a verified custom domain, or the platform subdomain again, the school's main address. */
    public function makePrimary(Domain $domain): void
    {
        if ($domain->school_id === null || $domain->verified_at === null) {
            throw ValidationException::withMessages(['domain' => __('console.domain_not_verified')]);
        }

        DB::connection('platform')->transaction(function () use ($domain) {
            Domain::on('platform')->where('school_id', $domain->school_id)->whereKeyNot($domain->id)->update(['is_primary' => false]);
            $domain->forceFill(['is_primary' => true])->save();
        });
        $this->audit->record('domain.made_primary', $domain, null, ['host' => $domain->host], label: $domain->host);
    }

    public function remove(Domain $domain): void
    {
        if ($domain->kind !== DomainKind::Custom || $domain->is_primary) {
            throw ValidationException::withMessages(['domain' => __('console.domain_cannot_remove')]);
        }

        $domain->delete();
        $this->resolver->forget($domain->host);
        $this->audit->record('domain.removed', $domain, ['host' => $domain->host], null, label: $domain->host);
    }
}
