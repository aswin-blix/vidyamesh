<?php

namespace App\Modules\Fees\Enums;

/** What raised a demand (decision 116). Part A raises them from fee structures only. */
enum DemandSource: string
{
    /** An installment of a fee structure the student's fee plan charges. */
    case Structure = 'structure';
    /** Another module's charge, through the charge posting API. */
    case Charge = 'charge';
    case LateFee = 'late_fee';
    /** Dues carried from an earlier year. */
    case Arrear = 'arrear';
    /** Dues brought in when a school starts on Vidyamesh. */
    case Opening = 'opening';
}
