<?php

namespace App\Platform\Identity\Services;

use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Locks a login after too many wrong passwords or codes. Counted per login,
 * not per IP address, so guessing from many addresses does not get more tries.
 */
final class Lockout
{
    public function __construct(private readonly Cache $cache) {}

    /** Seconds until the login can be tried again, or 0 if it is not locked. */
    public function secondsLocked(string $login): int
    {
        $until = (int) $this->cache->get($this->key($login, 'until'), 0);

        return max(0, $until - now()->getTimestamp());
    }

    /** Count a wrong attempt. Returns true if this attempt locked the login. */
    public function fail(string $login): bool
    {
        $seconds = (int) config('identity.lockout.minutes') * 60;
        $key = $this->key($login, 'count');

        $this->cache->add($key, 0, $seconds);
        $count = (int) $this->cache->increment($key);

        if ($count >= (int) config('identity.lockout.attempts')) {
            $this->cache->put($this->key($login, 'until'), now()->getTimestamp() + $seconds, $seconds);
            $this->cache->forget($key);

            return true;
        }

        return false;
    }

    public function clear(string $login): void
    {
        $this->cache->forget($this->key($login, 'count'));
        $this->cache->forget($this->key($login, 'until'));
    }

    private function key(string $login, string $part): string
    {
        return 'identity:lockout:'.hash('sha256', $login).':'.$part;
    }
}
