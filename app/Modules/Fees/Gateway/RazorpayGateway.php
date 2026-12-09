<?php

namespace App\Modules\Fees\Gateway;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Razorpay's REST API, with the school's own key ID and secret (basic authentication). Called
 * through Laravel's HTTP client, so no Razorpay package is needed (decision 124).
 */
final class RazorpayGateway implements PaymentGateway
{
    public function check(string $keyId, string $keySecret): ?string
    {
        try {
            $response = Http::withBasicAuth($keyId, $keySecret)->acceptJson()->timeout(10)
                ->get(rtrim((string) config('services.razorpay.base_url'), '/').'/payments', ['count' => 1]);
        } catch (ConnectionException) {
            return 'unreachable';
        }

        return match (true) {
            $response->successful() => null,
            $response->status() === 401 => 'keys_wrong',
            default => 'unreachable',
        };
    }
}
