<?php

namespace App\Modules\Books\Enums;

/** The kind of voucher a journal entry is (document 04, Section 9). */
enum VoucherType: string
{
    case Receipt = 'receipt';
    case Payment = 'payment';
    case Journal = 'journal';
    case Contra = 'contra';
    /** Posted by the system from another record, such as a fee demand. */
    case System = 'system';
}
