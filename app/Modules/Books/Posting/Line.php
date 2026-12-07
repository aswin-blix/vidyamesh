<?php

namespace App\Modules\Books\Posting;

use App\Modules\Books\Models\Account;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * One line of an entry to post: an account (or the system key a rule asks for, such as `cash`),
 * a debit or a credit as a decimal string, and whose balance it is.
 */
final readonly class Line
{
    public BigDecimal $debit;

    public BigDecimal $credit;

    public function __construct(
        public Account|string $account,
        string $debit = '0',
        string $credit = '0',
        public ?Model $party = null,
        public ?string $narration = null,
    ) {
        $this->debit = BigDecimal::of($debit)->toScale(2);
        $this->credit = BigDecimal::of($credit)->toScale(2);
        if ($this->debit->isNegative() || $this->credit->isNegative() || $this->debit->isZero() === $this->credit->isZero()) {
            throw new InvalidArgumentException('A journal line is either a debit or a credit, above zero.');
        }
    }

    public static function debit(Account|string $account, string $amount, ?Model $party = null, ?string $narration = null): self
    {
        return new self($account, $amount, '0', $party, $narration);
    }

    public static function credit(Account|string $account, string $amount, ?Model $party = null, ?string $narration = null): self
    {
        return new self($account, '0', $amount, $party, $narration);
    }
}
