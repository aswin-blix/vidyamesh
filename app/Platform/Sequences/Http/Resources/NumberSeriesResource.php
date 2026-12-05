<?php

namespace App\Platform\Sequences\Http\Resources;

use App\Platform\Sequences\Enums\ResetRule;
use App\Platform\Sequences\Models\NumberSequence;
use App\Platform\Sequences\Sequences;
use App\Platform\Sequences\SeriesDefinition;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A series with its format, its counters, and how its next number will look.
 *
 * @property NumberSequence $resource
 */
class NumberSeriesResource extends JsonResource
{
    /** @param  array<int, NumberSequence>  $counters */
    public function __construct(NumberSequence $series, private readonly SeriesDefinition $definition, private readonly array $counters = [])
    {
        parent::__construct($series);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $sequences = app(Sequences::class);
        $series = $this->resource;
        $rule = $series->reset_rule ?? ResetRule::Never;
        $year = $sequences->year();
        $period = $this->financialYear();

        $next = match ($rule) {
            ResetRule::Never => $series->next_value,
            ResetRule::Yearly => $this->counterFor($year),
            ResetRule::PerPeriod => $this->counterFor($period),
        };

        return [
            'key' => $this->definition->key,
            'label' => __($this->definition->label),
            'prefix' => (string) $series->prefix,
            'suffix' => (string) $series->suffix,
            'padding' => (int) $series->padding,
            'reset_rule' => $rule->value,
            'next_value' => $series->next_value,
            'example' => $sequences->formatOf($series)->render($next, $period, $year),
            'example_period' => $period,
            'periods' => array_map(fn (NumberSequence $c) => ['period' => $c->period_key, 'next_value' => $c->next_value], $this->counters),
        ];
    }

    private function counterFor(string $periodKey): int
    {
        foreach ($this->counters as $counter) {
            if ($counter->period_key === $periodKey) {
                return $counter->next_value;
            }
        }

        return 1;
    }

    /** The Indian financial year now, as "26-27": April to March. */
    private function financialYear(): string
    {
        $now = CarbonImmutable::now('Asia/Kolkata');
        $start = $now->month >= 4 ? $now->year : $now->year - 1;

        return sprintf('%02d-%02d', $start % 100, ($start + 1) % 100);
    }
}
