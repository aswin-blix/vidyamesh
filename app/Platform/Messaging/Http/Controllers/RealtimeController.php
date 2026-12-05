<?php

namespace App\Platform\Messaging\Http\Controllers;

use App\Platform\Messaging\Realtime\PersonalChannel;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;

/**
 * Where the screen listens for live updates: the Reverb connection's public settings and the
 * person's own channel here. Null when no Reverb is running; the screen then only polls.
 */
class RealtimeController
{
    public function __invoke(Tenancy $tenancy, PersonalChannel $channels): JsonResponse
    {
        $channel = config('broadcasting.default') === 'reverb' ? $channels->for((int) $tenancy->require()->userId) : null;

        if ($channel === null) {
            return response()->json(['data' => null]);
        }

        return response()->json(['data' => [
            'key' => config('broadcasting.connections.reverb.key'),
            'host' => config('reverb.client.host'),
            'port' => (int) config('reverb.client.port'),
            'scheme' => config('reverb.client.scheme'),
            'channel' => $channel,
        ]]);
    }
}
