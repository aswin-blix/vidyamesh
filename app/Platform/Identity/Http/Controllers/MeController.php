<?php

namespace App\Platform\Identity\Http\Controllers;

use App\Platform\Access\PermissionResolver;
use App\Platform\Identity\Enums\LoginEventType;
use App\Platform\Identity\Http\Resources\MeResource;
use App\Platform\Identity\Models\Membership;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Services\ClientContext;
use App\Platform\Identity\Services\SignIn;
use App\Platform\Identity\Services\SignInTickets;
use App\Platform\Identity\Store\LoginJournal;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MeController extends Controller
{
    private const HANDOFF = 'handoff';

    public function __construct(
        private readonly UserDirectory $users,
        private readonly PermissionResolver $permissions,
    ) {}

    public function show(Request $request, SignIn $signIn): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var Membership|null $active */
        $active = $request->attributes->get('vidyamesh.membership');

        $memberships = $this->users->memberships($user);

        $access = $active === null ? ['permissions' => [], 'two_factor' => false] : $this->permissions->describe($active);

        return response()->json(['data' => (new MeResource($user, $memberships->toBase(), $active, $access))->toArray($request)]);
    }

    /** Change the active membership on this address, for a person with two roles in one school. */
    public function switch(Request $request, Tenancy $tenancy, LoginJournal $journal): JsonResponse
    {
        $request->validate(['membership' => ['required', 'string', 'size:26']]);

        /** @var User $user */
        $user = $request->user();
        $context = $tenancy->require();

        $target = $this->users->membershipsIn($user, $context)->firstWhere('ulid', $request->input('membership'));

        if ($target === null) {
            throw ValidationException::withMessages(['membership' => __('auth.no_access')]);
        }

        $request->session()->put(SignIn::SESSION_MEMBERSHIP, $target->id);
        $this->users->touch($target);
        $journal->record(LoginEventType::Switched, $user, details: ['membership' => $target->ulid]);

        return response()->json(['data' => (new MeResource($user, $this->users->memberships($user)->toBase(), $target, $this->permissions->describe($target)))->toArray($request)]);
    }

    /**
     * Move to another school's address. Cookies belong to one address, so the
     * other address needs its own session: this gives a single-use ticket,
     * valid for 30 seconds, that only that address can redeem.
     */
    public function handoff(Request $request, SignInTickets $tickets, LoginJournal $journal): JsonResponse
    {
        $request->validate(['membership' => ['required', 'string', 'size:26']]);

        /** @var User $user */
        $user = $request->user();
        $target = $this->users->memberships($user)->firstWhere('ulid', $request->input('membership'));
        $host = $target === null ? null : $this->users->hostFor($target);

        if ($target === null || $host === null) {
            throw ValidationException::withMessages(['membership' => __('auth.no_access')]);
        }

        $token = $tickets->issue(self::HANDOFF, [
            'user_id' => $user->id,
            'membership_id' => $target->id,
            'host' => $host,
            'ip' => $request->ip(),
        ], (int) config('identity.handoff_seconds'));

        $journal->record(LoginEventType::Handoff, $user, details: ['to' => $host]);

        return response()->json(['url' => ClientContext::origin($request, $host).'/auth/handoff?token='.$token]);
    }

    public function redeem(Request $request, SignInTickets $tickets, SignIn $signIn): JsonResponse
    {
        $request->validate(['token' => ['required', 'string', 'size:64']]);

        $ticket = $tickets->redeem(self::HANDOFF, (string) $request->input('token'));
        $user = $ticket === null ? null : $this->users->find((int) $ticket['user_id']);

        $valid = $ticket !== null && $user !== null && $user->isActive()
            && $ticket['host'] === $request->getHost()
            && $ticket['ip'] === $request->ip()
            && $signIn->membershipsHere($user, $request)->contains('id', $ticket['membership_id']);

        if (! $valid) {
            throw ValidationException::withMessages(['token' => __('auth.handoff_invalid')]);
        }

        // Two-step sign-in was checked when this person first signed in, on the other address.
        $result = $signIn->complete($request, $user, 'handoff', []);
        $request->session()->put(SignIn::SESSION_MEMBERSHIP, (int) $ticket['membership_id']);

        return $this->signedIn($request, $result);
    }

    public function updateLocale(Request $request): JsonResponse
    {
        $request->validate(['locale' => ['required', 'in:en,ta,hi']]);

        /** @var User $user */
        $user = $request->user();
        $user->forceFill(['locale' => $request->input('locale')])->save();

        return response()->json(['locale' => $user->locale]);
    }
}
