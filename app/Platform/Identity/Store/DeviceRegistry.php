<?php

namespace App\Platform\Identity\Store;

use App\Platform\Identity\Enums\DevicePlatform;
use App\Platform\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** The browsers and phones a person is signed in on. */
final class DeviceRegistry
{
    public function register(User $user, string $name, DevicePlatform $platform, ?string $host, ?string $ip, ?string $pushToken = null, ?string $appVersion = null): UserDevice
    {
        return UserDevice::query()->create([
            'user_id' => $user->id,
            'name' => mb_substr($name, 0, 120),
            'platform' => $platform,
            'host' => $host,
            'push_token' => $pushToken,
            'app_version' => $appVersion,
            'last_seen_at' => now(),
            'last_ip' => $ip,
        ]);
    }

    public function active(int $deviceId, User $user): ?UserDevice
    {
        return UserDevice::query()
            ->whereKey($deviceId)
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->first();
    }

    /** @return Collection<int, UserDevice> */
    public function listFor(User $user): Collection
    {
        return UserDevice::query()
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->orderByDesc('last_seen_at')
            ->get();
    }

    public function findForUser(User $user, string $ulid): ?UserDevice
    {
        return UserDevice::query()->where('user_id', $user->id)->where('ulid', $ulid)->whereNull('revoked_at')->first();
    }

    /** Signs the device out: its session stops being valid and its token is deleted. */
    public function revoke(UserDevice $device): void
    {
        $device->forceFill(['revoked_at' => now(), 'push_token' => null, 'push_token_hash' => null])->save();
        AccessToken::query()->where('user_device_id', $device->id)->delete();
    }

    public function revokeAll(User $user, ?int $exceptDeviceId = null): int
    {
        $devices = UserDevice::query()
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->when($exceptDeviceId !== null, fn ($q) => $q->whereKeyNot($exceptDeviceId))
            ->get();

        $devices->each(fn (UserDevice $device) => $this->revoke($device));

        // Tokens that somehow have no device row go too.
        AccessToken::query()
            ->where('tokenable_id', $user->id)
            ->where('tokenable_type', $user->getMorphClass())
            ->when($exceptDeviceId !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('user_device_id')->orWhere('user_device_id', '!=', $exceptDeviceId)))
            ->delete();

        return $devices->count();
    }

    public function seen(UserDevice $device, ?string $ip): void
    {
        $minutes = (int) config('identity.device_touch_minutes');

        if ($device->last_seen_at === null || $device->last_seen_at->lt(now()->subMinutes($minutes)) || $device->last_ip !== $ip) {
            $device->forceFill(['last_seen_at' => now(), 'last_ip' => $ip])->save();
        }
    }

    /**
     * Sets or clears the token FCM gives this device's app (decision 67). A token belongs to one
     * device: another device holding it, the same person's or someone else's, loses it.
     */
    public function setPushToken(UserDevice $device, ?string $token): void
    {
        $hash = $token === null ? null : hash('sha256', $token);

        if ($hash !== null) {
            UserDevice::query()->where('push_token_hash', $hash)->whereKeyNot($device->id)->update(['push_token' => null, 'push_token_hash' => null]);
        }

        $device->forceFill(['push_token' => $token, 'push_token_hash' => $hash])->save();
    }

    public function hasPushToken(int $userId): bool
    {
        return $this->pushDevices($userId)->exists();
    }

    /** @return list<string> the push tokens of the person's signed-in devices */
    public function pushTokensFor(int $userId): array
    {
        /** @var list<string> $tokens */
        $tokens = $this->pushDevices($userId)->orderByDesc('last_seen_at')->limit(10)->pluck('push_token')->all();

        return $tokens;
    }

    /** FCM said the app was removed or the token is no longer valid. */
    public function forgetPushToken(string $token): void
    {
        UserDevice::query()->where('push_token_hash', hash('sha256', $token))->update(['push_token' => null, 'push_token_hash' => null]);
    }

    /** @return Builder<UserDevice> */
    private function pushDevices(int $userId): Builder
    {
        return UserDevice::query()->where('user_id', $userId)->whereNull('revoked_at')->whereNotNull('push_token');
    }
}
