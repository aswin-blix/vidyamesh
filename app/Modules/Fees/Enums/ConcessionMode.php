<?php

namespace App\Modules\Fees\Enums;

/** A concession takes a percentage off each installment it covers, or a fixed amount off each (decision 114). */
enum ConcessionMode: string
{
    case Percent = 'percent';
    case Fixed = 'fixed';
}
