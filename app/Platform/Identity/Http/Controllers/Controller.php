<?php

namespace App\Platform\Identity\Http\Controllers;

use App\Platform\Access\PermissionResolver;
use App\Platform\Identity\Http\Resources\MeResource;
use App\Platform\Identity\Models\Membership;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Tenancy\Tenancy;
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
        $active = $memberships->first();
        $body = ['data' => (new MeResource($user, $all, $active, $this->accessFor($user, $active)))->toArray($request)];

        if (isset($result['token'])) {
            $body['token'] = $result['token'];
        }

        return response()->json($body);
    }

    /**
     * What the new session may do here. Sign-in runs before the membership middleware,
     * so the person is put into the context for this one lookup.
     *
     * @return array{permissions: list<string>, two_factor: bool}
     */
    private function accessFor(User $user, ?Membership $active): array
    {
        $tenancy = app(Tenancy::class);
        $context = $tenancy->current();

        if ($active === null || $context === null) {
            return ['permissions' => [], 'two_factor' => false];
        }

        return $tenancy->run($context->withUser($user->id), fn () => app(PermissionResolver::class)->describe($active));
    }
}
