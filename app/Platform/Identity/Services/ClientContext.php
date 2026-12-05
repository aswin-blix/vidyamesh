<?php

namespace App\Platform\Identity\Services;

use App\Platform\Tenancy\DomainResolver;
use Illuminate\Http\Request;

/** Facts about where a request comes from that sign-in decisions depend on. */
final class ClientContext
{
    public const APP_HOST_ATTRIBUTE = 'vidyamesh.app_host';

    public static function appHost(): string
    {
        return config('identity.app_subdomain').'.'.config('tenancy.base_domain');
    }

    /** The mobile app's address, which belongs to no school. Signing in there gives an API token. */
    public static function isAppHost(Request $request): bool
    {
        return DomainResolver::normalize($request->getHost()) === self::appHost();
    }

    /** The scheme, host, and port of the request, for building links back to the same site. */
    public static function origin(Request $request, ?string $host = null): string
    {
        $port = $request->getPort();
        $suffix = in_array($port, [80, 443], true) ? '' : ':'.$port;

        return $request->getScheme().'://'.($host ?? $request->getHost()).$suffix;
    }
}
