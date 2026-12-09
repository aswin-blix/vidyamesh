<?php

namespace App\Modules\Fees\Gateway;

use App\Modules\Fees\Models\GatewayAccount;
use Illuminate\Validation\ValidationException;

/** Picks the provider for an account (decision 124): Razorpay, or the stand-in where it is allowed. */
final class Gateways
{
    /** @return list<string> */
    public static function providers(): array
    {
        return config('services.gateway.fake_allowed') ? [GatewayAccount::RAZORPAY, GatewayAccount::FAKE] : [GatewayAccount::RAZORPAY];
    }

    public function for(string $provider): PaymentGateway
    {
        if (! in_array($provider, self::providers(), true)) {
            throw ValidationException::withMessages(['provider' => __('fees.gateway.provider_unknown')]);
        }

        return $provider === GatewayAccount::FAKE ? app(FakeGateway::class) : app(RazorpayGateway::class);
    }
}
