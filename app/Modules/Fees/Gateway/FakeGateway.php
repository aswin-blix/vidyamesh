<?php

namespace App\Modules\Fees\Gateway;

/**
 * A stand-in gateway that takes no money (decision 124), for the demo and for trying the flow
 * before a school's merchant account is approved. Refused in production. Keys starting "wrong"
 * fail the check, so the screens' refusal can be seen.
 */
final class FakeGateway implements PaymentGateway
{
    public function check(string $keyId, string $keySecret): ?string
    {
        return str_starts_with($keyId, 'wrong') ? 'keys_wrong' : null;
    }
}
