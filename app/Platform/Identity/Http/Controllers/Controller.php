<?php

namespace App\Platform\Identity\Http\Controllers;

use App\Platform\Identity\Http\Resources\MeResource;
use App\Platform\Identity\Models\Membership;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Store\UserDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

abstract class Controller
{
    /**
     * @param  array<string, mixed>  $result
     */
    protected function signedIn(Request $request, array $result): JsonResponse
    {
        if (($result['two_factor'] ?? false) === true) {
            return response()->json(['two_factor' => true, 'challenge' => $result['challenge']]);
        }

        /** @var User $user */
        $user = $result['user'];
        /** @var Collection<int, Membership> $memberships */
        $memberships = $result['memberships'];

        // The same shape as GET /me: every membership, with the one in use here marked active.
        $all = app(UserDirectory::class)->memberships($user)->toBase();
        $body = ['data' => (new MeResource($user, $all, $memberships->first()))->toArray($request)];

        if (isset($result['token'])) {
            $body['token'] = $result['token'];
        }

        return response()->json($body);
    }
}
