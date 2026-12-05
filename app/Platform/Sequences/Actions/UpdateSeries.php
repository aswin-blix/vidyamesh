<?php

namespace App\Platform\Sequences\Actions;

use App\Platform\Audit\AuditLogger;
use App\Platform\Sequences\Enums\ResetRule;
use App\Platform\Sequences\Models\NumberSequence;
use App\Platform\Sequences\Sequences;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Change a series' format, and optionally move its counter forward. Numbers already
 * given keep the format they were given in; only the next ones change.
 */
final class UpdateSeries
{
    public function __construct(private readonly Sequences $sequences, private readonly AuditLogger $audit) {}

    /** @param  array{prefix: ?string, suffix: ?string, padding: int, reset_rule: string, next_value?: int}  $data */
    public function handle(string $key, array $data, ?int $entity = null): NumberSequence
    {
        $definition = Sequences::definition($key);

        return DB::transaction(function () use ($definition, $data, $entity) {
            $series = $this->sequences->lockedSeries($definition, $entity);
            $before = $this->snapshot($series);

            if (isset($data['next_value']) && $data['next_value'] < $series->next_value) {
                throw ValidationException::withMessages([
                    'next_value' => __('sequences.backwards', ['next' => $series->next_value]),
                ]);
            }

            $series->fill([
                'prefix' => $data['prefix'] ?? '',
                'suffix' => $data['suffix'] ?? '',
                'padding' => $data['padding'],
                'reset_rule' => ResetRule::from($data['reset_rule']),
                'next_value' => $data['next_value'] ?? $series->next_value,
            ])->save();

            $after = $this->snapshot($series);
            $changed = array_keys(array_diff_assoc($after, $before));

            if ($changed !== []) {
                $this->audit->record(
                    'number_series.updated',
                    $series,
                    old: array_intersect_key($before, array_flip($changed)),
                    new: array_intersect_key($after, array_flip($changed)),
                    label: __($definition->label),
                );
            }

            return $series;
        });
    }

    /** @return array<string, string|int> */
    private function snapshot(NumberSequence $series): array
    {
        return [
            'prefix' => (string) $series->prefix,
            'suffix' => (string) $series->suffix,
            'padding' => (int) $series->padding,
            'reset_rule' => ($series->reset_rule ?? ResetRule::Never)->value,
            'next_value' => $series->next_value,
        ];
    }
}
