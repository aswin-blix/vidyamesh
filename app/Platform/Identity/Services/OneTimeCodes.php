<?php

namespace App\Platform\Identity\Services;

use App\Platform\Identity\Contracts\IdentityNotifier;
use App\Platform\Identity\Exceptions\SignInRefused;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Six-digit sign-in codes sent by text message. Stored hashed, valid for five
 * minutes, used once, at most five tries. Limited per number, per IP address,
 * and per school per day, because every code costs the school money.
 */
final class OneTimeCodes
{
    public function __construct(
        private readonly Cache $cache,
        private readonly IdentityNotifier $notifier,
    ) {}

    /**
     * Apply the limits, then send a code if the caller says the number may have one.
     * The limits apply either way, so the reply time and the limits do not reveal
     * whether the number is registered.
     *
     * A purpose other than sign-in keeps its codes apart: a sign-up code never signs anyone in.
     *
     * @return bool whether a code was sent
     */
    public function request(string $mobile, string $ip, string $tenantKey, bool $eligible, string $purpose = 'sign-in'): bool
    {
        $this->throttle("otp:resend:{$mobile}", 1, (int) config('identity.otp.resend_seconds'));
        $this->throttle("otp:number:{$mobile}", (int) config('identity.otp.per_number_per_hour'), 3600);
        $this->throttle("otp:ip:{$ip}", (int) config('identity.otp.per_ip_per_hour'), 3600);

        if (! $eligible) {
            return false;
        }

        // The daily cap counts only codes that are really sent.
        $tenantLimit = "otp:tenant:{$tenantKey}";
        if (RateLimiter::tooManyAttempts($tenantLimit, (int) config('identity.otp.per_tenant_per_day'))) {
            report(new \RuntimeException("Daily sign-in code cap reached for {$tenantKey}."));

            return false;
        }
        RateLimiter::hit($tenantLimit, 86400);

        $digits = (int) config('identity.otp.digits');
        $code = str_pad((string) random_int(0, 10 ** $digits - 1), $digits, '0', STR_PAD_LEFT);
        $minutes = (int) config('identity.otp.minutes');

        $this->cache->put($this->key($mobile, $purpose), ['hash' => hash('sha256', $code), 'attempts' => 0], $minutes * 60);
        $this->notifier->sendOtp($mobile, $code, $minutes, $purpose);

        return true;
    }

    /** True if the code is right. A right code is deleted at once; so is one tried too often. */
    public function verify(string $mobile, string $code, string $purpose = 'sign-in'): bool
    {
        $key = $this->key($mobile, $purpose);
        /** @var array{hash: string, attempts: int}|null $stored */
        $stored = $this->cache->get($key);

        if ($stored === null) {
            return false;
        }

        if (hash_equals($stored['hash'], hash('sha256', $code))) {
            $this->cache->forget($key);

            return true;
        }

        $stored['attempts']++;

        if ($stored['attempts'] >= (int) config('identity.otp.attempts')) {
            $this->cache->forget($key);
        } else {
            // Keep the original expiry roughly: the remaining time is not tracked, so
            // a wrong try never extends a code beyond its full validity.
            $this->cache->put($key, $stored, (int) config('identity.otp.minutes') * 60);
        }

        return false;
    }

    private function throttle(string $key, int $max, int $decaySeconds): void
    {
        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw SignInRefused::throttled(RateLimiter::availableIn($key));
        }

        RateLimiter::hit($key, $decaySeconds);
    }

    private function key(string $mobile, string $purpose): string
    {
        return 'identity:otp:'.($purpose === 'sign-in' ? '' : $purpose.':').hash('sha256', $mobile);
    }
}
