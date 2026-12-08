<?php

namespace App\Modules\Books\Contracts\Posting;

use App\Modules\SchoolSetup\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/** A student's advance balance applied to their demands. */
final readonly class AdvanceApplied extends PostingEvent
{
    /** @param  list<Allocation>  $allocations */
    public function __construct(LegalEntity $entity, CarbonImmutable $date, Model $source, string $narration, Model $party, public array $allocations, ?string $occasion = null)
    {
        parent::__construct($entity, $date, $source, $narration, $party, $occasion);
    }

    protected function kind(): string
    {
        return 'fees.advance_applied';
    }
}
