<?php

namespace App\Modules\Books\Contracts\Posting;

use App\Modules\SchoolSetup\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Demands reach their accrual date: a student's installments, a late fee, a cheque bounce charge
 * or another module's charge, each on its fee head's account. On accrual basis the student owes
 * them (less what was paid ahead); on cash basis nothing is posted.
 */
final readonly class FeesAccrued extends PostingEvent
{
    /** @param  list<FeeLine>  $lines */
    public function __construct(LegalEntity $entity, CarbonImmutable $date, Model $source, string $narration, Model $party, public array $lines, ?string $occasion = null)
    {
        parent::__construct($entity, $date, $source, $narration, $party, $occasion);
    }

    protected function kind(): string
    {
        return 'fees.accrued';
    }
}
