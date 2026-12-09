<?php

namespace App\Modules\Books\Contracts;

use App\Modules\SchoolSetup\Models\LegalEntity;

/**
 * The accounts in which money waits between where it was paid and the bank (decision 124): a
 * payment gateway account's clearing account, in the group mapped as gateway_group, mapped as
 * gateway_clearing:{id}. A module asks for it when it connects a gateway account and again before
 * each posting, as the entity's books may be set up after the account was connected.
 */
interface ClearingAccounts
{
    /** Opens the gateway account's clearing account if the entity's books are set up and it has none; answers whether it exists now. */
    public function gateway(LegalEntity $entity, int $gatewayAccountId, string $name): bool;
}
