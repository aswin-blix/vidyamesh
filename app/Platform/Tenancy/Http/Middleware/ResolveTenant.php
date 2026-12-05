<?php

namespace App\Platform\Tenancy\Http\Middleware;

use App\Platform\Tenancy\DomainResolver;
use App\Platform\Tenancy\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Works out the tenant from the request host and holds it for the life of the
 * request. Nothing the client sends in the body or query string is used.
 *
 * Whether the signed-in user may enter this workspace is checked by the
 * membership middleware, after authentication.
 */
class ResolveTenant
{
    public function __construct(
        private readonly DomainResolver $resolver,
        private readonly Tenancy $tenancy,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $resolved = $this->resolver->resolve($request->getHost());

        // Unknown, unverified, pending, deleted, and closed all look the same from outside.
        if ($resolved === null || ! $resolved->isReachable()) {
            abort(404, __('tenancy.workspace_not_found'));
        }

        if ($resolved->isReadOnly() && ! $request->isMethodSafe() && ! $request->route()?->getAction('allow_when_read_only')) {
            abort(403, __('tenancy.workspace_read_only'));
        }

        $this->tenancy->begin($resolved->toContext());

        try {
            return $next($request);
        } finally {
            $this->tenancy->end();
        }
    }
}
