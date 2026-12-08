<?php

namespace App\Modules\Fees\Enums;

/**
 * The order in which a payment settles a student's dues (decision 118; document 10, Section 3.5):
 * the oldest due date first, then the lower fee head priority; or the fee head priority first.
 */
enum AllocationOrder: string
{
    case DueDate = 'due_date';
    case Priority = 'priority';
}
