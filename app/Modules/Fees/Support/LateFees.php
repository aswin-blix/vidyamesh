<?php

namespace App\Modules\Fees\Support;

use App\Modules\Fees\Enums\LateFeeMode;
use App\Modules\Fees\Models\LateFeeRule;
use Brick\Math\BigDecimal;

/**
 * What an installment paid so many days after its due date costs in late fee under a rule
 * (decision 114; document 10, Section 3.4). Nothing within the grace days. Flat: the amount.
 * Per day: the amount for each day after the grace days. Slab: the amount of the highest slab
 * whose days the payment is later than. Never more than the cap. The one place this is worked
 * out: the rule's examples show it, and the ledger (M3) charges it.
 */
final class LateFees
{
    public static function amount(LateFeeRule $rule, int $daysLate): string
    {
        if ($daysLate <= $rule->grace_days) {
            return '0.00';
        }

        $fee = match ($rule->mode) {
            LateFeeMode::Flat => BigDecimal::of((string) $rule->amount),
            LateFeeMode::PerDay => BigDecimal::of((string) $rule->amount)->multipliedBy($daysLate - $rule->grace_days),
            LateFeeMode::Slab => collect($rule->slabs ?? [])->sortBy('days')
                ->filter(fn (array $slab) => $daysLate > (int) $slab['days'])
                ->reduce(fn (BigDecimal $at, array $slab) => BigDecimal::of((string) $slab['amount']), BigDecimal::zero()),
        };

        if ($rule->cap_amount !== null) {
            $fee = BigDecimal::min($fee, BigDecimal::of($rule->cap_amount));
        }

        return (string) $fee->toScale(2);
    }
}
