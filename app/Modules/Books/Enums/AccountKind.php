<?php

namespace App\Modules\Books\Enums;

/** What an account records (document 10, Section 4). */
enum AccountKind: string
{
    case Asset = 'asset';
    case Liability = 'liability';
    case Fund = 'fund';
    case Income = 'income';
    case Expense = 'expense';

    /** Assets and expenses grow by debits; the others by credits. */
    public function debitNormal(): bool
    {
        return in_array($this, [self::Asset, self::Expense], true);
    }
}
