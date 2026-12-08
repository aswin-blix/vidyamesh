<?php

namespace App\Modules\Books\Contracts\Posting;

use App\Modules\SchoolSetup\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An approved refund paid out, in cash or from a bank account. `from` is what it comes out of, as
 * approved less what was set off, for cash basis, which posts the refund only now.
 */
final readonly class RefundPaid extends PostingEvent
{
    /** @param  list<FeeLine>  $from */
    public function __construct(LegalEntity $entity, CarbonImmutable $date, Model $source, string $narration, Model $party, public PaidInto $paidFrom, public array $from, ?string $occasion = null)
    {
        parent::__construct($entity, $date, $source, $narration, $party, $occasion);
    }

    protected function kind(): string
    {
        return 'fees.refund_paid';
    }
}
