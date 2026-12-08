<?php

namespace App\Modules\Fees\Support;

use App\Modules\Books\Models\FiscalYear;
use App\Modules\SchoolSetup\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * The first day of a legal entity's books (decisions 116, 118): as set, or its first fiscal
 * year's; null before it has any. Dues accrued and money received before it are in the opening
 * balances and post nothing.
 */
final class BooksStart
{
    public static function of(LegalEntity $entity): ?CarbonImmutable
    {
        if ($entity->books_start_on !== null) {
            return $entity->books_start_on;
        }
        $first = FiscalYear::query()->where('legal_entity_id', $entity->id)->orderBy('starts_on')->first();

        return $first?->starts_on;
    }
}
