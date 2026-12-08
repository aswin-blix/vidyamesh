<?php

namespace App\Modules\Books\Posting;

use App\Modules\Books\Models\Account;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;

/**
 * Builds an entry's lines for a posting rule: amounts on one side of one account for one party are
 * added together, and nothing is written for zero, so a rule can name every case it covers.
 */
final class Lines
{
    /** @var array<string, array{0: Account|string, 1: BigDecimal, 2: BigDecimal, 3: ?Model}> */
    private array $lines = [];

    public function debit(Account|string $account, BigDecimal|string $amount, ?Model $party = null): self
    {
        return $this->add($account, BigDecimal::of((string) $amount), true, $party);
    }

    public function credit(Account|string $account, BigDecimal|string $amount, ?Model $party = null): self
    {
        return $this->add($account, BigDecimal::of((string) $amount), false, $party);
    }

    /** @return list<Line> */
    public function all(): array
    {
        $lines = [];
        foreach ($this->lines as [$account, $debit, $credit, $party]) {
            $lines[] = new Line($account, (string) $debit, (string) $credit, $party);
        }

        return $lines;
    }

    /** @param  iterable<BigDecimal|string>  $amounts */
    public static function sum(iterable $amounts): BigDecimal
    {
        $total = BigDecimal::zero();
        foreach ($amounts as $amount) {
            $total = $total->plus((string) $amount);
        }

        return $total->toScale(2);
    }

    private function add(Account|string $account, BigDecimal $amount, bool $debit, ?Model $party): self
    {
        if ($amount->isNegative()) {
            throw new \InvalidArgumentException('A posting rule never posts a negative amount.');
        }
        if ($amount->isZero()) {
            return $this;
        }
        $name = $account instanceof Account ? "id:{$account->id}" : $account;
        $key = implode('|', [$name, $debit ? 'dr' : 'cr', $party === null ? '' : $party->getMorphClass().':'.$party->getKey()]);
        $line = $this->lines[$key] ?? [$account, BigDecimal::zero(), BigDecimal::zero(), $party];
        $line[$debit ? 1 : 2] = $line[$debit ? 1 : 2]->plus($amount);
        $this->lines[$key] = $line;

        return $this;
    }
}
