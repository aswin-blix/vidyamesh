<?php

namespace App\Platform\Identity\Services;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Str;

/**
 * Short-lived, single-use tickets kept in Redis: a password-correct login
 * waiting for its two-step code, and a handoff to another school's address.
 * The client holds only a random token; everything else stays on the server.
 */
final class SignInTickets
{
    public function __construct(private readonly Cache $cache) {}

    /** @param array<string, mixed> $data */
    public function issue(string $kind, array $data, int $seconds): string
    {
        $token = Str::random(64);
        $this->cache->put($this->key($kind, $token), $data, $seconds);

        return $token;
    }

    /** @return array<string, mixed>|null */
    public function peek(string $kind, string $token): ?array
    {
        $data = $this->cache->get($this->key($kind, $token));

        return is_array($data) ? $data : null;
    }

    /**
     * Returns the ticket and destroys it, so it can never be used twice.
     *
     * @return array<string, mixed>|null
     */
    public function redeem(string $kind, string $token): ?array
    {
        $data = $this->cache->pull($this->key($kind, $token));

        return is_array($data) ? $data : null;
    }

    public function forget(string $kind, string $token): void
    {
        $this->cache->forget($this->key($kind, $token));
    }

    private function key(string $kind, string $token): string
    {
        return "identity:ticket:{$kind}:".hash('sha256', $token);
    }
}
