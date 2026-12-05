<?php

namespace App\Platform\Sequences\Actions;

use App\Platform\Audit\AuditLogger;
use App\Platform\Sequences\Models\NumberSequence;
use App\Platform\Sequences\Sequences;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Move one period's counter forward, for example to continue a paper receipt book
 * the school used before Vidyamesh. Never backward.
 */
final class AdvanceCounter
{
    public function __construct(private readonly Sequences $sequences, private readonly AuditLogger $audit) {}

    public function handle(NumberSequence $counter, int $nextValue): NumberSequence
    {
        $definition = Sequences::definition($counter->key);

        return DB::transaction(function () use ($counter, $nextValue, $definition) {
            // The series first, then the counter: the same order as taking a number.
            $this->sequences->lockedSeries($definition, $counter->legal_entity_id);
            $counter = NumberSequence::query()->whereKey($counter->id)->lockForUpdate()->firstOrFail();

            if ($nextValue < $counter->next_value) {
                throw ValidationException::withMessages([
                    'next_value' => __('sequences.backwards', ['next' => $counter->next_value]),
                ]);
            }

            if ($nextValue !== $counter->next_value) {
                $this->audit->record(
                    'number_series.advanced',
                    $counter,
                    old: ['period' => $counter->period_key, 'next_value' => $counter->next_value],
                    new: ['period' => $counter->period_key, 'next_value' => $nextValue],
                    label: __($definition->label),
                );
                $counter->next_value = $nextValue;
                $counter->save();
            }

            return $counter;
        });
    }
}
