<?php

namespace App\Modules\Books\Contracts\Posting;

use App\Modules\SchoolSetup\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An accrued demand reduced by a concession, a waiver or a write-off. On cash basis nothing is
 * posted: the income was never recorded.
 */
final readonly class FeesReduced extends PostingEvent
{
    public function __construct(LegalEntity $entity, CarbonImmutable $date, Model $source, string $narration, Model $party, public ReductionKind $reduction, public string $amount, ?string $occasion = null)
    {
        parent::__construct($entity, $date, $source, $narration, $party, $occasion);
    }

    protected function kind(): string
    {
        return 'fees.reduced';
    }
}
