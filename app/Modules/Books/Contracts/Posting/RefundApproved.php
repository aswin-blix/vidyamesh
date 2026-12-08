<?php

namespace App\Modules\Books\Contracts\Posting;

use App\Modules\SchoolSetup\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A refund approved: what it comes out of (a fee head's income, Caution Deposits, or the advance
 * balance), first set against the student's open demands (`settles`), the rest owed to the payer.
 * On cash basis only the set-off is posted now, and the rest when it is paid.
 */
final readonly class RefundApproved extends PostingEvent
{
    /**
     * @param  list<FeeLine>  $from
     * @param  list<Allocation>  $settles
     */
    public function __construct(LegalEntity $entity, CarbonImmutable $date, Model $source, string $narration, Model $party, public array $from, public array $settles = [], ?string $occasion = null)
    {
        parent::__construct($entity, $date, $source, $narration, $party, $occasion);
    }

    protected function kind(): string
    {
        return 'fees.refund_approved';
    }
}
