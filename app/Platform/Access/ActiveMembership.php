<?php

namespace App\Platform\Access;

use App\Platform\Identity\Models\Membership;

/**
 * The membership the signed-in person is acting through, for one request.
 * Set by the membership middleware; reset between requests and jobs.
 */
final class ActiveMembership
{
    private ?Membership $membership = null;

    public function set(?Membership $membership): void
    {
        $this->membership = $membership;
    }

    public function get(): ?Membership
    {
        return $this->membership;
    }
}
