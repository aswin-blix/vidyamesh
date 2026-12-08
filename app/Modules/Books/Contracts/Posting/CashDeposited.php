<?php

namespace App\Modules\Books\Contracts\Posting;

use App\Modules\SchoolSetup\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/** The fee counter's cash deposited in the entity's bank at day end (document 10, Section 10). */
final readonly class CashDeposited extends PostingEvent
{
    public function __construct(LegalEntity $entity, CarbonImmutable $date, Model $source, string $narration, public int $bankAccountId, public string $amount, ?string $occasion = null)
    {
        parent::__construct($entity, $date, $source, $narration, null, $occasion);
    }

    protected function kind(): string
    {
        return 'books.cash_deposited';
    }
}
