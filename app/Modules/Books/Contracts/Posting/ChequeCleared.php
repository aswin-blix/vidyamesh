<?php

namespace App\Modules\Books\Contracts\Posting;

use App\Modules\SchoolSetup\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/** A cheque received earlier is credited to the entity's bank account. */
final readonly class ChequeCleared extends PostingEvent
{
    public function __construct(LegalEntity $entity, CarbonImmutable $date, Model $source, string $narration, public int $bankAccountId, public string $amount, ?string $occasion = null)
    {
        parent::__construct($entity, $date, $source, $narration, null, $occasion);
    }

    protected function kind(): string
    {
        return 'books.cheque_cleared';
    }
}
