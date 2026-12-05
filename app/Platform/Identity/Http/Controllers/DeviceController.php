<?php

namespace App\Platform\Identity\Http\Controllers;

use App\Platform\Identity\Enums\LoginEventType;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Services\SignIn;
use App\Platform\Identity\Store\AccessToken;
use App\Platform\Identity\Store\DeviceRegistry;
use App\Platform\Identity\Store\LoginJournal;
use App\Platform\Identity\Store\UserDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The browsers and phones a person is signed in on, and signing them out. */
class DeviceController
{
    public function __construct(private readonly DeviceRegistry $devices) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $current = $this->currentDeviceId($request, $user);

        return response()->json([
            'data' => $this->devices->listFor($user)->map(fn (UserDevice $d) => [
                'id' => $d->ulid,
                'name' => $d->name,
                'platform' => $d->platform->value,
                'host' => $d->host,
                'last_seen_at' => $d->last_seen_at?->toIso8601String(),
                'signed_in_at' => $d->created_at->toIso8601String(),
                'current' => $d->id === $current,
            ])->values()->all(),
        ]);
    }

    public function destroy(Request $request, string $device, LoginJournal $journal): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $row = $this->devices->findForUser($user, $device);

        abort_if($row === null, 404);

        $isCurrent = $row->id === $this->currentDeviceId($request, $user);
        $this->devices->revoke($row);
        $journal->record(LoginEventType::DeviceRevoked, $user, details: ['device' => $row->ulid]);

        if ($isCurrent && $request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
        }

        return response()->json(['message' => 'Signed out of that device.']);
    }

    public function destroyOthers(Request $request, LoginJournal $journal): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $count = $this->devices->revokeAll($user, $this->currentDeviceId($request, $user));
        $journal->record(LoginEventType::DeviceRevoked, $user, details: ['others' => $count]);

        return response()->json(['signed_out' => $count]);
    }

    /** The app on this device tells where its push notifications go, or that it no longer takes them. */
    public function pushToken(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['present', 'nullable', 'string', 'min:20', 'max:4096']]);

        /** @var User $user */
        $user = $request->user();
        $id = $this->currentDeviceId($request, $user);
        $device = $id === null ? null : $this->devices->active($id, $user);

        abort_if($device === null, 404);

        $this->devices->setPushToken($device, $data['token']);

        return response()->json(['data' => ['push' => $data['token'] !== null]]);
    }

    private function currentDeviceId(Request $request, User $user): ?int
    {
        $token = $user->currentAccessToken();

        if ($token instanceof AccessToken) {
            return $token->user_device_id;
        }

        $id = $request->hasSession() ? $request->session()->get(SignIn::SESSION_DEVICE) : null;

        return is_int($id) ? $id : null;
    }
}
