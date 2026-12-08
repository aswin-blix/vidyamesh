<?php

namespace App\Modules\Fees\Payments;

use App\Modules\Fees\Enums\AllocationOrder;
use App\Modules\Fees\Models\FeeDemand;
use Illuminate\Support\Collection;

/**
 * The order in which money settles dues (decision 118; document 10, Section 3.5): by the school's
 * setting, the oldest due date first and then the lower fee head priority, or the priority first;
 * a family's dues as one list. The due raised first breaks a tie.
 */
final class Allocation
{
    /**
     * @param  Collection<int, FeeDemand>  $demands  with their heads
     * @return Collection<int, FeeDemand>
     */
    public static function order(Collection $demands, AllocationOrder $order): Collection
    {
        $key = fn (FeeDemand $d) => $order === AllocationOrder::DueDate
            ? [$d->due_on->toDateString(), $d->head->allocation_priority, $d->id]
            : [$d->head->allocation_priority, $d->due_on->toDateString(), $d->id];

        return $demands->sort(fn (FeeDemand $a, FeeDemand $b) => $key($a) <=> $key($b))->values();
    }
}
