<?php

namespace App\Modules\Books\Contracts\Posting;

use App\Modules\SchoolSetup\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Money received from a payer, at the counter, by cheque or online: what it settled, and what was
 * left over for the student's advance balance.
 */
final readonly class PaymentReceived extends PostingEvent
{
    /** @param  list<Allocation>  $allocations */
    public function __construct(LegalEntity $entity, CarbonImmutable $date, Model $source, string $narration, Model $party, public PaidInto $into, public array $allocations, public string $advance = '0.00', ?string $occasion = null)
    {
        parent::__construct($entity, $date, $source, $narration, $party, $occasion);
    }

    protected function kind(): string
    {
        return 'fees.payment_received';
    }
}
