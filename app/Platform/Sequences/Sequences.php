<?php

namespace App\Platform\Sequences;

use App\Platform\Modules\Ownership;
use App\Platform\Sequences\Enums\ResetRule;
use App\Platform\Sequences\Models\NumberSequence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Hands out numbers: admission, receipt, TC, voucher, employee code.
 *
 *     $no = $sequences->next('receipt', entity: $legalEntityId, period: '27-28');   // "SMS/27-28/000124"
 *
 * The number is taken under a row lock inside the caller's transaction: two people can never
 * get the same number, and a transaction that rolls back gives its number back, so receipt
 * and TC series have no gaps. The owning table still has its own unique index.
 */
final class Sequences
{
    private const TIMEZONE = 'Asia/Kolkata';

    /** A module's series are left out and refused while the module is off (decision 80). */
    public const KIND = 'number_series';

    /** @var array<string, SeriesDefinition> */
    private static array $series = [];

    /** A module declares each series it uses, in its service provider. */
    public static function define(SeriesDefinition $definition): void
    {
        self::$series[$definition->key] = $definition;
        Ownership::record(self::KIND, $definition->key);
    }

    public static function definition(string $key): SeriesDefinition
    {
        $definition = self::$series[$key] ?? throw new InvalidArgumentException("No number series [{$key}] is defined.");
        Ownership::require(self::KIND, $key);

        return $definition;
    }

    /** @return array<string, SeriesDefinition> */
    public static function definitions(): array
    {
        ksort(self::$series);

        return Ownership::only(self::KIND, self::$series);
    }

    /** Take the next number. Must be called inside the transaction that stores it. */
    public function next(string $key, ?int $entity = null, ?string $period = null): string
    {
        $definition = self::definition($key);

        if (DB::connection('tenant')->transactionLevel() === 0) {
            throw new LogicException('Take a number inside the transaction that stores it, so a rollback gives it back.');
        }

        $series = $this->lockedSeries($definition, $entity);
        $rule = $series->reset_rule ?? ResetRule::Never;
        $year = $this->year();
        $counter = $series;

        if ($rule !== ResetRule::Never) {
            $periodKey = $rule === ResetRule::Yearly ? $year : $this->periodKey($period, $key);
            $counter = $this->lockedRow($key, $entity, $periodKey, []);
        }

        $value = $counter->next_value;
        $counter->next_value = $value + 1;
        $counter->save();

        return $this->formatOf($series)->render($value, $period, $year);
    }

    /** How many numbers the series has handed out: in the period named, for one that starts again each period. */
    public function taken(string $key, ?int $entity = null, ?string $period = null): int
    {
        self::definition($key);
        $row = NumberSequence::query()->where('key', $key)->where('legal_entity_id', $entity)->where('period_key', $period ?? NumberSequence::SERIES)->first();

        return $row === null ? 0 : (int) $row->next_value - 1;
    }

    /** The series row, created with the module's default format if this school has none yet. */
    public function series(string $key, ?int $entity = null): NumberSequence
    {
        $definition = self::definition($key);

        return NumberSequence::query()
            ->where('key', $key)->where('legal_entity_id', $entity)->where('period_key', NumberSequence::SERIES)
            ->first() ?? new NumberSequence($this->defaults($definition, $entity));
    }

    public function formatOf(NumberSequence $series): SequenceFormat
    {
        return new SequenceFormat((string) $series->prefix, (int) $series->padding, (string) $series->suffix);
    }

    public function year(): string
    {
        return CarbonImmutable::now(self::TIMEZONE)->format('Y');
    }

    /**
     * Lock the series row for this transaction. Locking it first, every time, means a
     * change to the format waits for numbers being taken, and the other way round.
     */
    public function lockedSeries(SeriesDefinition $definition, ?int $entity): NumberSequence
    {
        return $this->lockedRow($definition->key, $entity, NumberSequence::SERIES, $this->defaults($definition, $entity));
    }

    /** @param  array<string, mixed>  $values */
    private function lockedRow(string $key, ?int $entity, string $periodKey, array $values): NumberSequence
    {
        $match = ['key' => $key, 'legal_entity_id' => $entity, 'period_key' => $periodKey];

        // Insert-or-find runs in a savepoint, so losing the race to insert does not end the transaction.
        $row = NumberSequence::query()->createOrFirst($match, $values);

        return NumberSequence::query()->whereKey($row->id)->lockForUpdate()->firstOrFail();
    }

    private function periodKey(?string $period, string $key): string
    {
        if ($period === null || preg_match('/^[A-Za-z0-9-]{1,20}$/', $period) !== 1) {
            throw new InvalidArgumentException("Number series [{$key}] starts again each period: name the period, such as \"27-28\".");
        }

        return $period;
    }

    /** @return array<string, mixed> */
    private function defaults(SeriesDefinition $definition, ?int $entity): array
    {
        return [
            'key' => $definition->key,
            'legal_entity_id' => $entity,
            'period_key' => NumberSequence::SERIES,
            'prefix' => $definition->format->prefix,
            'suffix' => $definition->format->suffix,
            'padding' => $definition->format->padding,
            'reset_rule' => $definition->resetRule,
            'next_value' => 1,
        ];
    }
}
