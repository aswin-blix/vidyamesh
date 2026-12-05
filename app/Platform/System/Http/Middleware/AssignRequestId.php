<?php

namespace App\Platform\System\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every request an ID, so one request can be followed through the logs.
 * The screen sends X-Request-Id; anything that does not look like an ID is replaced.
 * The ID goes into every log line and back in the response.
 */
class AssignRequestId
{
    public const HEADER = 'X-Request-Id';

    public function handle(Request $request, Closure $next): Response
    {
        $given = (string) $request->headers->get(self::HEADER, '');
        $id = preg_match('/\A[A-Za-z0-9-]{8,64}\z/', $given) === 1 ? $given : (string) Str::uuid();

        $request->headers->set(self::HEADER, $id);
        Log::withContext(['request_id' => $id]);

        $response = $next($request);
        $response->headers->set(self::HEADER, $id);

        return $response;
    }
}
