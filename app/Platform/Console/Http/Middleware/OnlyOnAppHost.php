<?php

namespace App\Platform\Console\Http\Middleware;

use App\Platform\Tenancy\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public sign-up answers only on the address that belongs to no school (decision 74).
 * There the tenant middleware sets no context; on a school or the console it does.
 */
class OnlyOnAppHost
{
    public function __construct(private readonly Tenancy $tenancy) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_if($this->tenancy->current() !== null, 404);

        return $next($request);
    }
}
