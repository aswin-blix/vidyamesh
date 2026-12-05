<?php

namespace App\Platform\Identity\Http\Middleware;

use App\Platform\Identity\Services\SignIn;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses what support must not do as someone else (decision 76): change their password or
 * two-step sign-in, sign out their devices, or move to another membership or school.
 */
class NotWhileImpersonating
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession() && $request->session()->has(SignIn::SESSION_IMPERSONATION)) {
            abort(403, __('auth.impersonation.not_allowed'));
        }

        return $next($request);
    }
}
