<?php

namespace App\Modules\Fees\Gateway;

/**
 * A payment gateway provider (document 12, Section 3; decision 124), for one school's merchant
 * account. Card and UPI details never reach Vidyamesh: the provider's own checkout takes them.
 * Orders, payments, webhooks and settlements join in parts B and C of M5.
 */
interface PaymentGateway
{
    /** Whether the keys work: null when they do, or why not (`keys_wrong`, `unreachable`). */
    public function check(string $keyId, string $keySecret): ?string;
}
